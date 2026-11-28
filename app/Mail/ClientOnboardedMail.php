<?php

namespace App\Mail;

use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ClientOnboardedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Organization $organization,
        public array $details = []
    ) {
        $clientName = $this->details['client_name'] ?? $this->organization->name;
        $this->subject = "New Client Onboarded – {$clientName}";
    }

    public function build(): self
    {
        return $this->subject($this->subject)
            ->view('emails.client-onboarded');
    }
}
