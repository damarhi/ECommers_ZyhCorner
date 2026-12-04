<?php

namespace App\Mail;

use App\Models\ProdukKedaluwarsa;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuratProdukKadaluarsaKasir extends Mailable
{
    use Queueable, SerializesModels;

    public $expiredProduct;

    /**
     * Create a new message instance.
     */
    public function __construct(ProdukKedaluwarsa $expiredProduct)
    {
        $this->expiredProduct = $expiredProduct;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $productName = $this->expiredProduct->product->product_name ?? 'Produk';
        return $this->subject('[Zyh Corner] PERINGATAN: Produk Kadaluarsa - ' . $productName)
                    ->view('surel.produk-kadaluarsa-kasir');
    }
}
