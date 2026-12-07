<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuratOtp extends Mailable
{
    use Queueable, SerializesModels;

    public string $otp;

    public string $subjectText;

    /**
     * Create a new message instance.
     */
    public function __construct(string|int $otp, string $subjectText = 'Kode Verifikasi Zyh Corner')
    {
        $this->otp = (string) $otp;
        $this->subjectText = $subjectText;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->subject($this->subjectText)
            ->view('surel.otp', ['otp' => $this->otp]);
    }
}
