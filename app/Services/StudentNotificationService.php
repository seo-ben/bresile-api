<?php

namespace App\Services;

use App\Models\EmailOutbox;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class StudentNotificationService
{
    /**
     * Crée une notification In-App pour l'étudiant et lui envoie automatiquement un e-mail récapitulatif.
     */
    public static function notify(
        User $user,
        string $type,
        string $title,
        string $body,
        ?string $actionTab = 'overview',
        string $tone = 'info',
        ?string $icon = null,
        bool $sendEmail = true
    ): UserNotification {
        $resolvedIcon = $icon ?: match ($tone) {
            'success' => 'fa-circle-check',
            'warning' => 'fa-triangle-exclamation',
            'danger'  => 'fa-circle-xmark',
            default   => 'fa-bell',
        };

        $notification = UserNotification::create([
            'user_id'    => $user->id,
            'type'       => $type,
            'title'      => mb_substr($title, 0, 180),
            'body'       => $body,
            'action_tab' => $actionTab ?: 'overview',
            'icon'       => $resolvedIcon,
            'tone'       => $tone,
            'email_sent' => false,
        ]);

        if ($sendEmail && ! empty($user->email)) {
            $sent = self::sendEmailCopy($user, $title, $body, $actionTab);
            if ($sent) {
                $notification->update(['email_sent' => true]);
            }
        }

        return $notification;
    }

    protected static function sendEmailCopy(User $user, string $title, string $body, ?string $actionTab = null): bool
    {
        try {
            $site = SiteSettingsService::get();
            $siteName = $site['site_name'] ?? 'Brasil·É';
            $fromEmail = $site['contact_email'] ?? config('mail.from.address', 'contact@brasil-e.com');
            $frontendUrl = rtrim((string) config('app.frontend_url', env('FRONTEND_URL', 'https://bresile.wasmer.app')), '/');
            $portalUrl = $frontendUrl . '/portail' . ($actionTab && $actionTab !== 'overview' ? ('?tab=' . urlencode($actionTab)) : '');

            $studentName = trim(($user->profile?->first_name ?? '') . ' ' . ($user->profile?->last_name ?? '')) ?: $user->email;
            $safeTitle = e($title);
            $safeBody = nl2br(e($body));
            $safeSiteName = e($siteName);
            $safeStudentName = e($studentName);

            $subject = "[{$siteName}] {$title}";

            $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<body style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f8fafc;padding:28px;color:#0f172a;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;padding:30px;border:1px solid #e2e8f0;">
    <div style="font-size:18px;font-weight:800;color:#0f172a;margin-bottom:14px;">{$safeSiteName}</div>
    <p style="margin:0 0 10px;font-size:14px;color:#334155;">Bonjour <strong>{$safeStudentName}</strong>,</p>
    <h2 style="margin:0 0 12px;font-size:17px;color:#1e3a8a;">{$safeTitle}</h2>
    <p style="margin:0 0 22px;font-size:14px;line-height:1.65;color:#334155;">{$safeBody}</p>
    <div style="text-align:center;margin:24px 0;">
      <a href="{$portalUrl}" style="display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:700;font-size:14px;">
        Accéder à mon Espace Étudiant
      </a>
    </div>
    <p style="margin:18px 0 0;font-size:12px;color:#64748b;border-top:1px solid #f1f5f9;padding-top:12px;">
      Notification automatique envoyée par {$safeSiteName}. Vous pouvez consulter l'ensemble de vos notifications à tout moment dans votre portail étudiant.
    </p>
  </div>
</body>
</html>
HTML;

            $outbox = EmailOutbox::create([
                'template_id' => null,
                'user_id'     => $user->id,
                'from_email'  => $fromEmail,
                'to_email'    => $user->email,
                'subject'     => $subject,
                'body_html'   => $html,
                'status'      => 'queued',
                'queued_at'   => now(),
            ]);

            Mail::html($html, function ($message) use ($user, $fromEmail, $siteName, $subject) {
                $message->to($user->email)
                    ->from($fromEmail, $siteName)
                    ->subject($subject);
            });

            $outbox->update([
                'status'  => 'sent',
                'sent_at' => now(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Notification email non envoyé : ' . $e->getMessage(), [
                'user_id' => $user->id,
                'email'   => $user->email,
            ]);
            return false;
        }
    }
}
