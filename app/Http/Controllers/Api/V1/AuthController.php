<?php

namespace App\Http\Controllers\Api\V1;

use App\DTOs\RegisterStudentDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\UserResource;
use App\Models\EmailOutbox;
use App\Models\User;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\SiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AuthService $authService
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('previous_level_certificate')) {
            $path = $request->file('previous_level_certificate')->store('level_certificates', 'public');
            $validated['previous_level_certificate_path'] = $path;
        }

        $dto = RegisterStudentDTO::fromArray($validated);
        $result = $this->authService->registerStudent($dto);

        return $this->successResponse(
            data: [
                'user'  => new UserResource($result['user']),
                'token' => $result['token'],
            ],
            message: 'Compte étudiant créé avec succès.',
            code: Response::HTTP_CREATED
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->authenticate(
            email: $request->input('email'),
            password: $request->input('password')
        );

        return $this->successResponse(
            data: [
                'user'  => new UserResource($result['user']),
                'token' => $result['token'],
            ],
            message: 'Connexion réussie.'
        );
    }

    public function me(Request $request): JsonResponse
    {
        \App\Services\CourseReservationService::releaseExpiredReservations();

        return $this->successResponse(
            data: new UserResource($request->user()->load(['profile', 'enrollments.level', 'enrollments.city', 'enrollments.offer.paymentPlans', 'enrollments.universityCourse.university', 'enrollments.installments', 'visaApplications.documents.file'])),
            message: 'Profil utilisateur récupéré.'
        );
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'first_name'    => 'required|string|max:100',
            'last_name'     => 'required|string|max:100',
            'birth_date'    => 'nullable|date',
            'phone'         => 'nullable|string|max:40',
            'country_code'  => 'nullable|string|max:10',
            'study_purpose' => 'nullable|string|max:120',
            'rhythm'        => 'nullable|string|in:day,evening',
        ]);

        if ($user->profile) {
            $user->profile->update([
                'first_name'   => $validated['first_name'],
                'last_name'    => $validated['last_name'],
                'birth_date'   => $validated['birth_date'] ?? $user->profile->birth_date,
                'phone'        => $validated['phone'] ?? $user->profile->phone,
                'country_code' => ! empty($validated['country_code']) ? strtoupper(substr(trim($validated['country_code']), 0, 2)) : $user->profile->country_code,
            ]);
        }

        $latestEnrollment = $user->enrollments()->latest('id')->first();
        if ($latestEnrollment) {
            $enrollmentUpdate = [];
            if (array_key_exists('study_purpose', $validated) && $validated['study_purpose'] !== null) {
                $enrollmentUpdate['study_purpose'] = $validated['study_purpose'];
            }
            if (! empty($validated['rhythm'])) {
                $enrollmentUpdate['rhythm'] = $validated['rhythm'];
            }
            if (! empty($enrollmentUpdate)) {
                $latestEnrollment->update($enrollmentUpdate);
            }
        }

        return $this->successResponse(
            data: new UserResource($user->fresh(['profile', 'enrollments.level', 'enrollments.city', 'enrollments.offer.paymentPlans', 'enrollments.installments', 'visaApplications.documents.file'])),
            message: 'Vos informations ont été mises à jour avec succès.'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(
            message: 'Déconnexion effectuée avec succès.'
        );
    }

    /**
     * Génère et envoie un code à 6 chiffres pour réinitialiser le mot de passe.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email'        => ['required', 'string', 'email', 'max:190'],
            'lang'         => ['nullable', 'string', 'in:fr,en,pt'],
            'frontend_url' => ['nullable', 'string', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $lang = $validated['lang'] ?? 'fr';
        $user = User::with('profile')->where('email', $email)->first();

        $debugCode = null;

        if ($user) {
            // Invalider les anciens codes non utilisés pour cet e-mail
            DB::table('password_reset_codes')
                ->where('email', $email)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            $code = (string) random_int(100000, 999999);

            DB::table('password_reset_codes')->insert([
                'email'      => $email,
                'code_hash'  => Hash::make($code),
                'attempts'   => 0,
                'expires_at' => now()->addMinutes(15),
                'used_at'    => null,
                'created_at' => now(),
            ]);

            $site = SiteSettingsService::get();
            $siteName = $site['site_name'] ?: 'École de Portugais';
            $fromEmail = $site['contact_email'] ?: config('mail.from.address', 'noreply@example.com');

            $frontendBase = rtrim((string) ($validated['frontend_url'] ?: config('app.frontend_url', 'https://bresile.wasmer.app')), '/');
            $resetLink = $frontendBase . '/mot-de-passe-oublie?email=' . urlencode($email) . '&code=' . urlencode($code);

            $studentName = trim(($user->profile?->first_name ?? '') . ' ' . ($user->profile?->last_name ?? '')) ?: $email;

            $subject = match ($lang) {
                'en'    => "[{$siteName}] Password Reset Code: {$code}",
                'pt'    => "[{$siteName}] Código de redefinição de senha: {$code}",
                default => "[{$siteName}] Code de réinitialisation du mot de passe : {$code}",
            };

            $greeting = match ($lang) {
                'en'    => "Hello {$studentName},",
                'pt'    => "Olá {$studentName},",
                default => "Bonjour {$studentName},",
            };

            $intro = match ($lang) {
                'en'    => "You requested to reset your password on <strong>{$siteName}</strong>. Use the 6-digit verification code below (valid for 15 minutes):",
                'pt'    => "Você solicitou a redefinição da sua senha na <strong>{$siteName}</strong>. Utilize o código de verificação de 6 dígitos abaixo (válido por 15 minutos):",
                default => "Vous avez demandé la réinitialisation de votre mot de passe sur <strong>{$siteName}</strong>. Utilisez le code de vérification à 6 chiffres ci-dessous (valable 15 minutes) :",
            };

            $btnLabel = match ($lang) {
                'en'    => 'Reset my password',
                'pt'    => 'Redefinir minha senha',
                default => 'Réinitialiser mon mot de passe',
            };

            $ignoreNotice = match ($lang) {
                'en'    => 'If you did not request this reset, you can safely ignore this email.',
                'pt'    => 'Se você não solicitou esta alteração, pode ignorar este e-mail com segurança.',
                default => 'Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet e-mail en toute sécurité.',
            };

            $bodyHtml = <<<HTML
<!DOCTYPE html>
<html lang="{$lang}">
<body style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f8fafc;padding:28px;color:#0f172a;">
  <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;padding:32px;border:1px solid #e2e8f0;">
    <h2 style="margin:0 0 12px;color:#0f172a;font-size:20px;">{$siteName}</h2>
    <p style="margin:0 0 12px;font-size:15px;">{$greeting}</p>
    <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#334155;">{$intro}</p>
    <div style="text-align:center;margin:24px 0;">
      <span style="display:inline-block;background:#eff6ff;border:1.5px solid #3b82f6;color:#1e3a8a;font-size:30px;font-weight:800;letter-spacing:8px;padding:14px 28px;border-radius:12px;">
        {$code}
      </span>
    </div>
    <div style="text-align:center;margin:24px 0;">
      <a href="{$resetLink}" style="display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:10px;font-weight:700;font-size:14px;">
        {$btnLabel}
      </a>
    </div>
    <p style="margin:20px 0 0;font-size:12px;color:#64748b;line-height:1.5;">{$ignoreNotice}</p>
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
                'body_html'   => $bodyHtml,
                'status'      => 'queued',
                'queued_at'   => now(),
            ]);

            try {
                Mail::html($bodyHtml, function ($message) use ($user, $fromEmail, $siteName, $subject) {
                    $message->to($user->email)
                        ->from($fromEmail, $siteName)
                        ->subject($subject);
                });

                $outbox->update([
                    'status'  => 'sent',
                    'sent_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Erreur envoi email réinitialisation mot de passe: ' . $e->getMessage(), [
                    'email' => $user->email,
                ]);
                $outbox->update([
                    'status'        => 'failed',
                    'error_message' => substr($e->getMessage(), 0, 500),
                ]);
            }

            // En mode développement local avec MAIL_MAILER=log, retourner le code pour faciliter le test immédiat
            if (app()->environment('local') && config('mail.default') === 'log') {
                $debugCode = $code;
            }
        }

        $neutralMessage = match ($lang) {
            'en'    => 'If an account matches this email address, a 6-digit verification code has been sent.',
            'pt'    => 'Se existir uma conta com este e-mail, um código de verificação de 6 dígitos foi enviado.',
            default => 'Si un compte correspond à cette adresse e-mail, un code de vérification à 6 chiffres vient d’être envoyé.',
        };

        return $this->successResponse(
            data: array_filter([
                'sent'       => true,
                'debug_code' => $debugCode,
            ], fn ($v) => $v !== null),
            message: $neutralMessage
        );
    }

    /**
     * Vérifie le code à 6 chiffres et enregistre le nouveau mot de passe.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email'                 => ['required', 'string', 'email', 'max:190'],
            'code'                  => ['required', 'string', 'size:6'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'lang'                  => ['nullable', 'string', 'in:fr,en,pt'],
        ]);

        $email = strtolower(trim($validated['email']));
        $code = trim($validated['code']);
        $lang = $validated['lang'] ?? 'fr';

        $record = DB::table('password_reset_codes')
            ->where('email', $email)
            ->whereNull('used_at')
            ->orderByDesc('id')
            ->first();

        $invalidMsg = match ($lang) {
            'en'    => 'Invalid or expired verification code. Please request a new code.',
            'pt'    => 'Código de verificação inválido ou expirado. Solicite um novo código.',
            default => 'Code de vérification invalide ou expiré. Veuillez demander un nouveau code.',
        };

        if (! $record || now()->greaterThan($record->expires_at)) {
            return $this->errorResponse($invalidMsg, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $record->attempts >= 5) {
            DB::table('password_reset_codes')->where('id', $record->id)->update(['used_at' => now()]);
            return $this->errorResponse($invalidMsg, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! Hash::check($code, $record->code_hash)) {
            DB::table('password_reset_codes')->where('id', $record->id)->increment('attempts');
            return $this->errorResponse($invalidMsg, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            return $this->errorResponse($invalidMsg, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($user, $record, $validated) {
            $user->update([
                'password_hash' => Hash::make($validated['password']),
            ]);

            DB::table('password_reset_codes')
                ->where('id', $record->id)
                ->update(['used_at' => now()]);

            // Révoquer les anciennes sessions actives pour sécurité
            $user->tokens()->delete();
        });

        try {
            app(AuditService::class)->log(
                eventType: 'password_reset',
                entity: $user,
                newValues: ['email' => $user->email],
                actorId: $user->id
            );
        } catch (\Throwable) {
            // Ne pas bloquer la réinitialisation si l'audit échoue
        }

        $successMsg = match ($lang) {
            'en'    => 'Your password has been successfully updated. You can now sign in.',
            'pt'    => 'Sua senha foi atualizada com sucesso. Você já pode entrar.',
            default => 'Votre mot de passe a été réinitialisé avec succès. Vous pouvez maintenant vous connecter.',
        };

        return $this->successResponse(
            data: ['reset' => true],
            message: $successMsg
        );
    }
}
