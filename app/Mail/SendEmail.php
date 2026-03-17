<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\User;

class SendEmail extends Mailable
{
    use Queueable, SerializesModels;
    
    public $data;
    public $userOtp;

    /**
     * Create a new message instance.
     */
    public function __construct(User $user)
    {
        $this->userOtp = $user->otp;
        $this->data = [
            'body' => 'Kode OTP untuk verifikasi email Anda adalah:',
            'body2' => 'Kode ini akan kadaluwarsa dalam 5 menit.',
            'otp' => $user->otp
        ];
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->view('auth.sendemail')
                    ->subject('Kode OTP Verifikasi Email - SIMEGA');
    }
}