<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Authenticator-app codes (Google Authenticator, Microsoft Authenticator and the like). */
class TwoFactor
{
    public function __construct(private Google2FA $google2fa = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The QR code an authenticator app scans to add this account. */
    public function qr(User $user, string $secret): string
    {
        $uri = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /**
     * Checks a 6-digit code, allowing one 30-second step of clock drift.
     * A code is accepted once only: the step it belongs to is remembered.
     */
    public function verify(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $step = $this->google2fa->verifyKeyNewer($secret, $code, $user->two_factor_last_step, 1);

        if ($step === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step === true ? $this->google2fa->getTimestamp() : $step])->save();

        return true;
    }

    /** Uses up one recovery code, if it is one of the user's. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtolower(trim($code));
        $codes = collect($user->two_factor_recovery_codes ?? []);
        $match = $codes->first(fn (string $saved) => hash_equals($saved, $code));

        if (! $match) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => $codes->reject(fn (string $saved) => $saved === $match)->values()->all()])->save();

        return true;
    }

    /** @return array<int, string> eight one-time codes like "k7f2m-9xq4d" */
    public function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
    }
}
