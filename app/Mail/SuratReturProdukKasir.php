<?php

namespace App\Mail;

use App\Models\Retur;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuratReturProdukKasir extends Mailable
{
    use Queueable, SerializesModels;

    public $return;

    /**
     * Create a new message instance.
     */
    public function __construct(Retur $return)
    {
        $this->return = $return;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $orderNum = $this->return->order->order_number ?? '#' . $this->return->id_pesanan;
        return $this->subject('[Zyh Corner] Pengajuan Retur Produk Baru - ' . $orderNum)
                    ->view('surel.retur-produk-kasir');
    }
}
