<?php

namespace App\Services;

use App\Mail\ProductionDailySummaryMail;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Builds the daily summary and sends one mail to every active user who may receive it. */
class ProductionDailySummaryMailer
{
    public function __construct(private ProductionDailySummary $summary)
    {
    }

    /** @return list<string> */
    public function recipients(): array
    {
        return User::permission('production_reports.mail.receive')->where('status', 1)->whereNotNull('email')->pluck('email')->unique()->values()->all();
    }

    /** "Name (email)" for each person who will get the mail, so the sender can see who it went to. */
    public function recipientLabels(): array
    {
        return User::permission('production_reports.mail.receive')->where('status', 1)->whereNotNull('email')->get(['name', 'email'])
            ->unique('email')->map(fn ($u) => $u->name.' ('.$u->email.')')->values()->all();
    }

    /** @return array{ok: bool, message: string} */
    public function send(?string $date = null, ?int $sentBy = null): array
    {
        $date ??= $this->summary->latestDate();
        $data = $date ? $this->summary->build($date) : null;

        if (! $data) {
            return ['ok' => false, 'message' => 'There is no DPR data to report yet, so no mail was sent.'];
        }

        $to = $this->recipients();
        if ($to === []) {
            return ['ok' => false, 'message' => 'Nobody is set to receive the summary mail. Give users the "Daily Summary Mail - receive" permission.'];
        }

        $mail = new ProductionDailySummaryMail($data, route('production_reports.index', ['month' => substr($data['date'], 0, 7)]));
        $status = 'sent';
        $error = null;

        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
            Log::error('Production summary mail failed: '.$e->getMessage());
        }

        EmailLog::create([
            'recipients' => implode(', ', $to), 'subject' => $mail->envelope()->subject, 'body' => 'Daily production summary for '.$data['date_label'].'.',
            'sent_by' => $sentBy, 'status' => $status, 'error' => $error,
        ]);

        return $status === 'sent'
            ? ['ok' => true, 'message' => 'Summary for '.$data['date_label'].' sent to '.count($to).' user(s): '.implode(', ', $this->recipientLabels()).'.']
            : ['ok' => false, 'message' => 'The mail could not be sent. Check the mail (SMTP) settings and try again.'];
    }
}
