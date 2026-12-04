<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfill(false);
    }

    public function backfill(bool $dryRun, bool $verify = false): void
    {
        DB::table('pesanans')->select('id', 'items')->chunkById(200, function ($orders) use ($dryRun, $verify) {
            DB::transaction(function () use ($orders, $dryRun, $verify) {
                foreach ($orders as $order) {
                    try {
                        $items = $order->items === null ? [] : json_decode($order->items, false, 512, JSON_THROW_ON_ERROR);
                        if (! is_array($items)) {
                            throw new UnexpectedValueException('expected a list of items');
                        }
                        $rows = [];
                        foreach ($items as $position => $item) {
                            if (! $item instanceof stdClass) {
                                throw new UnexpectedValueException('expected an item object');
                            }
                            $item = (array) $item;
                            $id = $this->alias($item, 'id', 'id_produk');
                            $name = $this->alias($item, 'name', 'nama_produk');
                            $qty = filter_var($this->alias($item, 'qty', 'quantity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
                            $image = $this->alias($item, 'image', 'img');
                            $text = $item['custom_text'] ?? null;
                            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255 || $qty === false
                                || ($id !== null && ! filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))
                                || ($text !== null && (! is_string($text) || mb_strlen($text) > 200))
                                || ($image !== null && (! is_string($image) || mb_strlen($image) > 2048))) {
                                throw new UnexpectedValueException("invalid item at position {$position}");
                            }
                            $rows[] = [
                                'pesanan_id' => $order->id,
                                'urutan' => $position,
                                'id_produk' => $id !== null && DB::table('produks')->where('id_produk', $id)->exists() ? $id : null,
                                'nama_produk' => $name,
                                'jumlah' => $qty,
                                'harga_satuan' => $this->money($item['price'] ?? null),
                                'harga_asli' => isset($item['original_price']) ? $this->money($item['original_price']) : null,
                                'teks_kustom' => $text,
                                'gambar_produk' => $image,
                            ];
                        }
                        if ($verify) {
                            $stored = DB::table('detail_pesanan')->where('pesanan_id', $order->id)->orderBy('urutan')->get();
                            if ($stored->count() !== count($rows)) {
                                throw new UnexpectedValueException('detail count differs from the source');
                            }
                            foreach ($rows as $i => $row) {
                                foreach ($row as $key => $value) {
                                    $actual = $stored[$i]->$key;
                                    $matches = $value === null || $actual === null
                                        ? $value === $actual
                                        : (in_array($key, ['harga_satuan', 'harga_asli'], true)
                                            ? number_format((float) $value, 4, '.', '') === number_format((float) $actual, 4, '.', '')
                                            : (string) $value === (string) $actual);
                                    if (! $matches) {
                                        throw new UnexpectedValueException("detail {$i} field {$key} differs from the source");
                                    }
                                }
                            }
                        }
                        if (! $dryRun) {
                            DB::table('detail_pesanan')->where('pesanan_id', $order->id)->delete();
                            foreach (array_chunk($rows, 100) as $batch) {
                                DB::table('detail_pesanan')->insert($batch);
                            }
                        }
                    } catch (JsonException | UnexpectedValueException $error) {
                        throw new RuntimeException("Cannot migrate order {$order->id}: {$error->getMessage()}", 0, $error);
                    }
                }
            });
        });
    }

    private function alias(array $item, string $first, string $second): mixed
    {
        $a = $item[$first] ?? null;
        $b = $item[$second] ?? null;
        if ($a !== null && $b !== null && (! is_scalar($a) || ! is_scalar($b) || (string) $a !== (string) $b)) {
            throw new UnexpectedValueException("conflicting {$first}/{$second}");
        }

        return $a ?? $b;
    }

    private function money(mixed $value): string
    {
        if ((! is_int($value) && ! is_float($value) && ! is_string($value))
            || ! preg_match('/^\d{1,13}(?:\.\d{1,4})?$/D', (string) $value)) {
            throw new UnexpectedValueException('invalid historical unit price');
        }

        return (string) $value;
    }

    public function down(): void
    {
        // The source column is unchanged. The schema migration owns removal of the detail table.
    }
};
