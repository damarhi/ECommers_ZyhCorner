<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Services\LayananLaporanPenjualan;
use Illuminate\Http\Request;

class PengendaliEkspor extends Controller
{
    /**
     * Ekspor seluruh data penjualan terfilter (Spreadsheet XML per-request / TSV AJAX).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|\Illuminate\Http\Response
     */
    public function exportAllSales(Request $request)
    {
        if ($request->has('gsheet') || $request->input('target') === 'google') {
            return redirect('https://docs.google.com/spreadsheets/d/1RzbBH2PJvgOCiCJ_HgpaI88q87uJQKDlAUwJn3XH4_E/edit?usp=sharing');
        }

        [$sales, $startDate, $endDate, , , $discountedProductIds] = LayananLaporanPenjualan::filterSales($request);
        $metrics = LayananLaporanPenjualan::calculateMetrics($sales, $startDate, $endDate);

        if ($request->wantsJson() || $request->ajax() || $request->input('format') === 'raw') {
            $tsv = $this->buildTsvData($sales, $metrics, $discountedProductIds, $startDate, $endDate);
            return response()->json(['success' => true, 'data' => $tsv]);
        }

        $xmlContent = $this->generateXmlSpreadsheetContent($sales, $metrics, $discountedProductIds, $startDate, $endDate);

        return response($xmlContent, 200, [
            'Content-Type' => 'application/vnd.ms-excel',
            'Content-Disposition' => 'attachment; filename="Laporan_Penjualan_Master.xls"',
            'Cache-Control' => 'no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Menyusun data teks berformat TSV dengan BOM UTF-8 (disanitasi dari injeksi formula) untuk clipboard Google Sheets / AJAX.
     */
    private function buildTsvData($sales, array $metrics, array $discountedProductIds, ?string $startDate, ?string $endDate): string
    {
        $clean = fn ($val) => str_replace(["\t", "\r", "\n"], ' ', LayananLaporanPenjualan::sanitizeSpreadsheetCell($val));

        $tsv = "\xEF\xBB\xBF";
        $tsv .= "LAPORAN PENJUALAN ZYH CORNER (TERFILTER)\n";
        $tsv .= "Periode Filter\t" . $clean(($startDate ?: 'Semua') . ' s.d. ' . ($endDate ?: 'Semua')) . "\n";
        $tsv .= "Total Pemasukan Asli (Bruto)\tRp " . number_format($metrics['totalPemasukkanAsli'], 0, ',', '.') . "\n";
        $tsv .= "Total Potongan Diskon\tRp " . number_format($metrics['totalPotonganDiskon'], 0, ',', '.') . "\n";
        $tsv .= "Total Pemasukan Setelah Diskon\tRp " . number_format($metrics['totalPemasukkanSetelahDiskon'], 0, ',', '.') . "\n";
        $tsv .= "Jumlah Produk Kadaluarsa\t" . number_format($metrics['jumlahProdukKadaluarsa'], 0, ',', '.') . " unit\n";
        $tsv .= "Total Harga Produk Kadaluarsa\tRp " . number_format($metrics['totalHargaKadaluarsa'], 0, ',', '.') . "\n";
        $tsv .= "Jumlah Retur Selesai\t" . number_format($metrics['jumlahReturSelesai'], 0, ',', '.') . " Item\n";
        $tsv .= "Total Harga Retur Selesai\tRp " . number_format($metrics['totalHargaReturSelesai'], 0, ',', '.') . "\n\n";

        // Table 1: Transaksi Penjualan Toko
        $tsv .= "--- RINCIAN TRANSAKSI PENJUALAN TOKO ---\n";
        $tsv .= "No. Pesanan\tTanggal Transaksi\tJenis Penjualan\tPelanggan\tEmail/Telepon\tStatus Pembayaran\tStatus Pesanan\tStatus Diskon\tTotal Omzet Bersih\n";
        foreach ($sales as $order) {
            $hasDisc = LayananLaporanPenjualan::orderHasDiscount($order, $discountedProductIds);
            $tsv .= implode("\t", [
                $clean($order->order_number),
                $order->created_at ? $order->created_at->format('d-m-Y H:i') : '-',
                $clean($order->sales_type === 'Offline' ? 'Kasir Toko' : 'Online'),
                $clean($order->customer_name ?? '-'),
                $clean($order->buyer_email ?? '-'),
                $clean($this->paymentStatusLabel($order->payment_status)),
                $clean($order->status_label),
                $hasDisc ? 'Ya (Promo Diskon)' : 'Tidak',
                'Rp ' . number_format($order->total ?? 0, 0, ',', '.')
            ]) . "\n";
        }

        // Table 2: Rincian Produk Kadaluarsa
        if ($metrics['expiredProductsList']->count() > 0) {
            $tsv .= "\n--- RINCIAN PRODUK KEDALUWARSA ---\n";
            $tsv .= "Nama Produk Kadaluarsa\tTanggal Kadaluarsa\tJumlah Stok\tHarga Satuan\tTotal Nominal Kerugian\n";
            foreach ($metrics['expiredProductsList'] as $exp) {
                $stockNumber = LayananLaporanPenjualan::parseStockQuantity($exp->stock_quantity);
                $unitPrice = $exp->product ? (float) $exp->product->price : 0.0;
                $subtotalLoss = $unitPrice * $stockNumber;
                $tsv .= implode("\t", [
                    $clean($exp->product->product_name ?? 'Produk Dihapus'),
                    $exp->expiry_date ? date('d-m-Y', strtotime($exp->expiry_date)) : '-',
                    $stockNumber . ' unit',
                    'Rp ' . number_format($unitPrice, 0, ',', '.'),
                    'Rp ' . number_format($subtotalLoss, 0, ',', '.')
                ]) . "\n";
            }
        }

        // Table 3: Rincian Produk Retur Selesai
        if ($metrics['returnedProductsList']->count() > 0) {
            $tsv .= "\n--- RINCIAN PRODUK RETUR SELESAI ---\n";
            $tsv .= "No. Pesanan\tNama Pelanggan\tNama Produk Retur\tAlasan Retur\tTanggal Retur\tStatus Retur\tEstimasi Nominal Retur\n";
            foreach ($metrics['returnedProductsList'] as $return) {
                $pPrice = $metrics['returResolvedPrices'][$return->id]
                    ?? LayananLaporanPenjualan::resolveReturnNominal($return, $metrics['productMapByName'], $metrics['orderMapByNumber']);
                $tsv .= implode("\t", [
                    $clean($return->order_id ?? '-'),
                    $clean($return->customer_name ?? '-'),
                    $clean($return->product_name ?? '-'),
                    $clean($return->reason ?? '-'),
                    $return->return_date ? date('d-m-Y', strtotime($return->return_date)) : '-',
                    $clean($return->status_label),
                    'Rp ' . number_format($pPrice, 0, ',', '.')
                ]) . "\n";
            }
        }

        return $tsv;
    }

    /**
     * Membuat konten XML Excel Spreadsheet 2003 per-request secara langsung di memori (tanpa menumpuk ke file bersama di storage).
     */
    private function generateXmlSpreadsheetContent($sales, array $metrics, array $discountedProductIds, ?string $startDate, ?string $endDate): string
    {
        $xmlCell = fn ($val) => htmlspecialchars(LayananLaporanPenjualan::sanitizeSpreadsheetCell($val), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sheetName = 'Laporan ' . date('d-m H.i.s');

        $wsXml = ' <Worksheet ss:Name="' . htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '">' . "\n";
        $wsXml .= '  <Table>' . "\n";

        // Summary Rows
        $wsXml .= '   <Row><Cell ss:StyleID="Header"><Data ss:Type="String">LAPORAN PENJUALAN ZYH CORNER (TERFILTER)</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Periode Filter</Data></Cell><Cell><Data ss:Type="String">' . $xmlCell(($startDate ?: 'Semua') . ' s.d. ' . ($endDate ?: 'Semua')) . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Total Pemasukan Asli (Bruto)</Data></Cell><Cell><Data ss:Type="String">Rp ' . number_format($metrics['totalPemasukkanAsli'], 0, ',', '.') . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Total Potongan Diskon</Data></Cell><Cell><Data ss:Type="String">Rp ' . number_format($metrics['totalPotonganDiskon'], 0, ',', '.') . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Total Pemasukan Setelah Diskon</Data></Cell><Cell><Data ss:Type="String">Rp ' . number_format($metrics['totalPemasukkanSetelahDiskon'], 0, ',', '.') . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Jumlah Produk Kadaluarsa</Data></Cell><Cell><Data ss:Type="String">' . number_format($metrics['jumlahProdukKadaluarsa'], 0, ',', '.') . ' unit</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Total Harga Produk Kadaluarsa</Data></Cell><Cell><Data ss:Type="String">Rp ' . number_format($metrics['totalHargaKadaluarsa'], 0, ',', '.') . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Jumlah Retur Selesai</Data></Cell><Cell><Data ss:Type="String">' . number_format($metrics['jumlahReturSelesai'], 0, ',', '.') . ' Item</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row><Cell><Data ss:Type="String">Total Harga Retur Selesai</Data></Cell><Cell><Data ss:Type="String">Rp ' . number_format($metrics['totalHargaReturSelesai'], 0, ',', '.') . '</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row></Row>' . "\n";

        // Table 1: Transaksi Penjualan Toko
        $wsXml .= '   <Row><Cell ss:StyleID="Header"><Data ss:Type="String">RINCIAN TRANSAKSI PENJUALAN TOKO</Data></Cell></Row>' . "\n";
        $wsXml .= '   <Row>';
        $headers = ['No. Pesanan', 'Tanggal Transaksi', 'Jenis Penjualan', 'Pelanggan', 'Email/Telepon', 'Status Pembayaran', 'Status Pesanan', 'Status Diskon', 'Total Omzet Bersih'];
        foreach ($headers as $h) {
            $wsXml .= '<Cell ss:StyleID="SubHeader"><Data ss:Type="String">' . htmlspecialchars($h, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
        }
        $wsXml .= '</Row>' . "\n";

        foreach ($sales as $order) {
            $hasDisc = LayananLaporanPenjualan::orderHasDiscount($order, $discountedProductIds);

            $wsXml .= '   <Row>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->order_number) . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->created_at ? $order->created_at->format('d-m-Y H:i') : '-') . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->sales_type === 'Offline' ? 'Kasir Toko' : 'Online') . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->customer_name ?? '-') . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->buyer_email ?? '-') . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($this->paymentStatusLabel($order->payment_status)) . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($order->status_label) . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($hasDisc ? 'Ya (Promo Diskon)' : 'Tidak') . '</Data></Cell>';
            $wsXml .= '<Cell><Data ss:Type="String">Rp ' . number_format($order->total ?? 0, 0, ',', '.') . '</Data></Cell>';
            $wsXml .= '</Row>' . "\n";
        }

        // Table 2: Rincian Produk Kadaluarsa
        if ($metrics['expiredProductsList']->count() > 0) {
            $wsXml .= '   <Row></Row>' . "\n";
            $wsXml .= '   <Row><Cell ss:StyleID="Header"><Data ss:Type="String">RINCIAN PRODUK KEDALUWARSA</Data></Cell></Row>' . "\n";
            $wsXml .= '   <Row>';
            $expHeaders = ['Nama Produk Kadaluarsa', 'Tanggal Kadaluarsa', 'Jumlah Stok', 'Harga Satuan', 'Total Nominal Kerugian'];
            foreach ($expHeaders as $h) {
                $wsXml .= '<Cell ss:StyleID="SubHeader"><Data ss:Type="String">' . htmlspecialchars($h, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
            }
            $wsXml .= '</Row>' . "\n";

            foreach ($metrics['expiredProductsList'] as $exp) {
                $stockNumber = LayananLaporanPenjualan::parseStockQuantity($exp->stock_quantity);
                $unitPrice = $exp->product ? (float) $exp->product->price : 0.0;
                $subtotalLoss = $unitPrice * $stockNumber;
                $wsXml .= '   <Row>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($exp->product->product_name ?? 'Produk Dihapus') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($exp->expiry_date ? date('d-m-Y', strtotime($exp->expiry_date)) : '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($stockNumber . ' unit') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">Rp ' . number_format($unitPrice, 0, ',', '.') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">Rp ' . number_format($subtotalLoss, 0, ',', '.') . '</Data></Cell>';
                $wsXml .= '</Row>' . "\n";
            }
        }

        // Table 3: Rincian Produk Retur Selesai
        if ($metrics['returnedProductsList']->count() > 0) {
            $wsXml .= '   <Row></Row>' . "\n";
            $wsXml .= '   <Row><Cell ss:StyleID="Header"><Data ss:Type="String">RINCIAN PRODUK RETUR SELESAI</Data></Cell></Row>' . "\n";
            $wsXml .= '   <Row>';
            $returnHeaders = ['No. Pesanan', 'Nama Pelanggan', 'Nama Produk Retur', 'Alasan Retur', 'Tanggal Retur', 'Status Retur', 'Estimasi Nominal Retur'];
            foreach ($returnHeaders as $h) {
                $wsXml .= '<Cell ss:StyleID="SubHeader"><Data ss:Type="String">' . htmlspecialchars($h, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
            }
            $wsXml .= '</Row>' . "\n";

            foreach ($metrics['returnedProductsList'] as $return) {
                $pPrice = $metrics['returResolvedPrices'][$return->id]
                    ?? LayananLaporanPenjualan::resolveReturnNominal($return, $metrics['productMapByName'], $metrics['orderMapByNumber']);

                $wsXml .= '   <Row>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->order_id ?? '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->customer_name ?? '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->product_name ?? '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->reason ?? '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->return_date ? date('d-m-Y', strtotime($return->return_date)) : '-') . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">' . $xmlCell($return->status_label) . '</Data></Cell>';
                $wsXml .= '<Cell><Data ss:Type="String">Rp ' . number_format($pPrice, 0, ',', '.') . '</Data></Cell>';
                $wsXml .= '</Row>' . "\n";
            }
        }

        $wsXml .= '  </Table>' . "\n";
        $wsXml .= ' </Worksheet>' . "\n";

        $stylesXml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" .
            '<?mso-application progid="Excel.Sheet"?>' . "\n" .
            '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n" .
            ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n" .
            ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n" .
            ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n" .
            ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n" .
            ' <Styles>' . "\n" .
            '  <Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Bottom"/><Font ss:FontName="Arial" ss:Size="10"/></Style>' . "\n" .
            '  <Style ss:ID="Header"><Font ss:FontName="Arial" ss:Size="11" ss:Color="#FFFFFF" ss:Bold="1"/><Interior ss:Color="#00B207" ss:Pattern="Solid"/></Style>' . "\n" .
            '  <Style ss:ID="SubHeader"><Font ss:FontName="Arial" ss:Size="10" ss:Color="#FFFFFF" ss:Bold="1"/><Interior ss:Color="#0284C7" ss:Pattern="Solid"/></Style>' . "\n" .
            ' </Styles>' . "\n";

        return $stylesXml . $wsXml . '</Workbook>';
    }

    /**
     * Ekspor CSV data pesanan aktif (disanitasi dari injeksi formula).
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function exportOrders()
    {
        $fileName = 'data-pesanan-online-' . date('Y-m-d-His') . '.csv';
        $orders = Pesanan::where('sales_type', 'Online')->orWhereNull('sales_type')->latest()->get();

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($orders) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputs($file, "sep=;\n");
            fputcsv($file, ['No. Pesanan', 'Tanggal', 'Pelanggan', 'Email', 'Status Pembayaran', 'Status Pesanan', 'Total Harga'], ';');

            foreach ($orders as $order) {
                fputcsv($file, [
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($order->order_number),
                    $order->created_at ? $order->created_at->format('d-m-Y H:i') : '-',
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($order->customer_name ?? '-'),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($order->buyer_email ?? '-'),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($this->paymentStatusLabel($order->payment_status)),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($order->status_label),
                    'Rp ' . number_format($order->total ?? 0, 0, ',', '.')
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function paymentStatusLabel(?string $status): string
    {
        return match (strtolower($status ?? '')) {
            'paid', 'dibayar' => 'Lunas',
            'cancelled', 'canceled' => 'Dibatalkan',
            'refunded' => 'Dikembalikan',
            default => 'Menunggu Pembayaran',
        };
    }
}
