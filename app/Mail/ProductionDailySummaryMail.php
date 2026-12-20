<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The daily production summary for management. */
class ProductionDailySummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $s output of ProductionDailySummary::build() */
    public function __construct(public array $s, public string $url)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Daily Production Summary - '.\Carbon\Carbon::parse($this->s['date'])->format('d M Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.production-daily-summary', with: ['s' => $this->s, 'url' => $this->url]);
    }
}
