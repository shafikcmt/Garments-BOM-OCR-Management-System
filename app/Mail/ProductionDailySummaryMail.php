<?php

namespace App\Mail;

use App\Exports\ProductionReportWorkbook;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The daily production report for management. The whole report is in the mail body, with the
 * same report attached as PDF and Excel. It carries no link to the system: many people on the
 * list have no login.
 */
class ProductionDailySummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $s output of ProductionDailySummary::build() */
    public function __construct(public array $s)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Daily Production Summary - '.\Carbon\Carbon::parse($this->s['date'])->format('d M Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.production-daily-summary', with: ['s' => $this->s, 'pdf' => false]);
    }

    /** "production-report-2026-12-13" */
    public function fileName(): string
    {
        return 'production-report-'.$this->s['date'];
    }

    public function pdf(): string
    {
        // The built-in PDF font has no true minus sign or round dot, so swap them for ones it has.
        $html = str_replace(['−', '●'], ['-', '•'], view('emails.production-daily-summary', ['s' => $this->s, 'pdf' => true])->render());

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'portrait')->output();
    }

    public function excel(): string
    {
        return \Maatwebsite\Excel\Facades\Excel::raw(new ProductionReportWorkbook($this->s), \Maatwebsite\Excel\Excel::XLSX);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf(), $this->fileName().'.pdf')->withMime('application/pdf'),
            Attachment::fromData(fn () => $this->excel(), $this->fileName().'.xlsx')->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
