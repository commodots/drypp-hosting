<?php

namespace App\\Mail;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Mail\\Mailable;
use Illuminate\\Queue\\SerializesModels;

class TransactionalEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $greeting,
        public array $lines,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}

    public function build(): static
    {
        return $this->view('emails.transactional', [
            'greeting' => $this->greeting,
            'lines' => $this->lines,
            'actionLabel' => $this->actionLabel,
            'actionUrl' => $this->actionUrl,
        ]);
    }
}
