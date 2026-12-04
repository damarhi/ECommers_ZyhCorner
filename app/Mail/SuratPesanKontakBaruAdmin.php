<?php

namespace App\Mail;

use App\Models\PesanKontak;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuratPesanKontakBaruAdmin extends Mailable
{
    use Queueable, SerializesModels;

    public $messageData;

    /**
     * Create a new message instance.
     *
     * @param PesanKontak $messageData
     */
    public function __construct(PesanKontak $messageData)
    {
        $this->messageData = $messageData;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject('[Zyh Corner] Pesan Kontak Baru: ' . $this->messageData->subject)
                    ->view('surel.pesan-kontak-baru-admin');
    }
}
