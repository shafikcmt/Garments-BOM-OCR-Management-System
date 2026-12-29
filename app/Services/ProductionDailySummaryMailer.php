<?php

namespace App\Services;

use App\Mail\ProductionDailySummaryMail;
use App\Models\EmailLog;
use App\Models\ProductionMailRecipient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Builds the daily summary and sends one mail to every active user who may receive it. */
class ProductionDailySummaryMailer
{
    public function __construct(private ProductionDailySummary $summary)
    {
    }

    /** Active recipients grouped as the mail needs them. If nobody is set as "To", the Cc people become "To" so the mail still goes out.
     *  @return array{to: list<string>, cc: list<string>, bcc: list<string>} */
    public function recipientGroups(): array
    {
        $rows = ProductionMailRecipient::active()->orderBy('email')->get(['email', 'recipient_type']);
        $g = ['to' => [], 'cc' => [], 'bcc' => []];
        foreach ($rows as $r) {
            $g[array_key_exists($r->recipient_type, $g) ? $r->recipient_type : 'to'][] = $r->email;
        }
        if ($g['to'] === [] && $g['cc'] !== []) {
            [$g['to'], $g['cc']] = [$g['cc'], []];
        }

        return $g;
    }

    /** @return list<string> every active address */
    public function recipients(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->recipientGroups()))));
    }

    /** "Name (email)" for each active recipient, so the sender can see who it went to. */
    public function recipientLabels(): array
    {
        return ProductionMailRecipient::active()->orderBy('email')->get()->map(fn ($r) => $r->label().($r->recipient_type === 'to' ? '' : ' ['.strtoupper($r->recipient_type).']'))->values()->all();
    }

    /** True when the server only writes mail to a log file (or memory) instead of delivering it. */
    public static function deliveryDisabled(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** @return array{ok: bool, message: string} */
    public function send(?string $date = null, ?int $sentBy = null): array
    {
        $newest = $date === null;
        $date ??= $this->summary->latestDate();
        $data = $date ? $this->summary->build($date) : null;
        if ($data && $newest) {
            $data['off_note'] = $this->summary->offDayNote($date);
        }

        if (! $data) {
            return ['ok' => false, 'message' => 'There is no DPR data to report yet, so no mail was sent.'];
        }

        $groups = $this->recipientGroups();
        $to = $this->recipients();
        if ($to === []) {
            return ['ok' => false, 'message' => 'Nobody is set to receive the summary mail. Add people on the Mail Recipients screen.'];
        }

        if (self::deliveryDisabled()) {
            EmailLog::create([
                'recipients' => implode(', ', $to), 'subject' => 'Daily production summary '.$data['date_label'], 'body' => 'Not delivered: the server mail setting is "'.config('mail.default').'".',
                'sent_by' => $sentBy, 'status' => 'failed', 'error' => 'Mail driver is "'.config('mail.default').'", so no real mail is sent.',
            ]);

            return ['ok' => false, 'message' => 'No mail was delivered. The server is set to log mails only, not to send them. Admin must set up Mail (SMTP) under Admin, Settings, then send again.'];
        }

        $mail = new ProductionDailySummaryMail($data);
        $status = 'sent';
        $error = null;

        try {
            Mail::to($groups['to'])->cc($groups['cc'])->bcc($groups['bcc'])->send($mail);
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
            Log::error('Production summary mail failed: '.$e->getMessage());
        }

        EmailLog::create([
            'recipients' => implode(', ', $to), 'subject' => $mail->envelope()->subject, 'body' => 'Daily production report for '.$data['date_label'].', with PDF and Excel attached.',
            'sent_by' => $sentBy, 'status' => $status, 'error' => $error,
        ]);

        return $status === 'sent'
            ? ['ok' => true, 'message' => 'Summary for '.$data['date_label'].' sent to '.count($to).' user(s): '.implode(', ', $this->recipientLabels()).'.']
            : ['ok' => false, 'message' => 'The mail could not be sent. Check the mail (SMTP) settings and try again.'];
    }
}
