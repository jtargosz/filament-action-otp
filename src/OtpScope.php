<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Jtargosz\ActionOtp\Contracts\ManagesCodes;
use Jtargosz\ActionOtp\Contracts\VerifiesExternalCodes;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use Jtargosz\ActionOtp\Support\OtpResult;
use LogicException;

/**
 * Who gets the code and which purpose it is stored under, for one action
 * call. A record action gets its own purpose per record, so a code sent for
 * one record never runs the action on another. Record, bulk and other
 * actions never share a purpose, even when they share a name.
 *
 * Session entries are kept per identifier, so another user on the same
 * session never inherits a pending code or a remembered confirmation. A
 * remembered confirmation is also kept per panel. A pending code is not, so
 * a code sent in one tab still works when the same page is open in another.
 *
 * @internal
 */
final class OtpScope
{
    private const PENDING = 'filament-action-otp.pending.';

    private const CONFIRMED = 'filament-action-otp.confirmed.';

    private function __construct(
        public readonly object $user,
        public readonly string $identifier,
        public readonly string $purpose,
        private readonly string $rememberPurpose,
        public readonly ?string $recordKey = null,
    ) {}

    public static function for(Action $action): self
    {
        $user = self::user();
        $livewire = $action->getLivewire()::class;
        $name = (string) $action->getName();
        $bulk = $action->isBulk();
        $recordKey = $bulk ? null : self::recordKey($action->getRecord());

        $panelId = self::panelId();

        return new self(
            $user,
            self::identifier($user),
            FilamentActionOtp::purpose($livewire, $name, $recordKey, $bulk),
            // Remembered per action and panel, not per record: all records
            // share one entry. Two panels can list the same page class, and a
            // confirmation in one must not count in the other.
            ($panelId === null ? '' : 'panel:'.$panelId.'|')
                .FilamentActionOtp::purpose($livewire, $name, $recordKey === null ? null : '*', $bulk),
            $recordKey,
        );
    }

    /**
     * The scope of the page confirmation of one panel (RequiresOtpConfirmation).
     */
    public static function forPage(string $panelId): self
    {
        $user = self::user();
        $purpose = 'filament:page:'.$panelId;

        return new self($user, self::identifier($user), $purpose, $purpose);
    }

    public function otp(): ManagesCodes
    {
        return ActionOtp::to($this->identifier)
            ->for($this->purpose)
            ->withChallenge($this->challenge());
    }

    /**
     * Checks a code of the authenticator app. Wrong codes share the lockout
     * with sent codes of this identifier.
     *
     * @param  Closure(string): bool  $check
     */
    public function verifyApp(string $code, Closure $check): OtpResult
    {
        $otp = ActionOtp::to($this->identifier)->for($this->purpose);

        // The facade can be swapped for another ManagesCodes implementation.
        // @phpstan-ignore instanceof.alwaysTrue
        if (! $otp instanceof VerifiesExternalCodes) {
            throw new LogicException('Authenticator app codes need laravel-action-otp 2.6 or later.');
        }

        return $otp->verifyWith(new OtpConfirmation, $code, $check);
    }

    public function notifiable(): object
    {
        return app()->bound('filament-action-otp.notifiable')
            ? app('filament-action-otp.notifiable')($this->user)
            : $this->user;
    }

    /**
     * Challenge of the code this session is waiting for. It lives in the
     * session, so the code works even when the request has no session bound
     * to the core package.
     */
    public function challenge(): ?string
    {
        $pending = session($this->sessionKey(self::PENDING, $this->purpose));

        if (! is_array($pending) || ! is_string($pending['challenge'] ?? null) || (int) ($pending['expires'] ?? 0) < Carbon::now()->unix()) {
            return null;
        }

        return $pending['challenge'];
    }

    public function rememberPending(string $challenge): void
    {
        $minutes = ActionPolicy::forClass(OtpConfirmation::class)->ttlMinutes;

        session()->put($this->sessionKey(self::PENDING, $this->purpose), [
            'challenge' => $challenge,
            'expires' => Carbon::now()->addMinutes($minutes)->unix(),
        ]);
    }

    public function forgetPending(): void
    {
        session()->forget($this->sessionKey(self::PENDING, $this->purpose));
    }

    public function isRemembered(?int $seconds): bool
    {
        if ($seconds === null || $seconds <= 0) {
            return false;
        }

        $confirmedAt = session($this->sessionKey(self::CONFIRMED, $this->rememberPurpose));

        return is_int($confirmedAt) && Carbon::now()->unix() - $confirmedAt <= $seconds;
    }

    public function remember(): void
    {
        session()->put($this->sessionKey(self::CONFIRMED, $this->rememberPurpose), Carbon::now()->unix());
    }

    /**
     * Masked destination for the modal, e.g. "j***@example.com". Null when the
     * identifier is not an email or phone number, or when the code may go
     * somewhere else.
     */
    public function destination(): ?string
    {
        if (! $this->sendsToIdentifier()) {
            return null;
        }

        if (filter_var($this->identifier, FILTER_VALIDATE_EMAIL)) {
            [$local, $domain] = explode('@', $this->identifier, 2);

            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        // Digits alone may be a user id, so a phone number needs a + or separators.
        if (preg_match('/^\+?[0-9 ()-]{7,}$/', $this->identifier) && ! ctype_digit($this->identifier)) {
            return '***'.substr(preg_replace('/\D/', '', $this->identifier) ?? '', -3);
        }

        return null;
    }

    private function sessionKey(string $prefix, string $purpose): string
    {
        return $prefix.sha1($this->identifier).'.'.sha1($purpose);
    }

    /**
     * The user is taken to receive the code at its identifier. Another
     * notifiable from notifyUsing() counts only when one of its routes is
     * the identifier.
     */
    private function sendsToIdentifier(): bool
    {
        $notifiable = $this->notifiable();

        if ($notifiable === $this->user) {
            return true;
        }

        if (! $notifiable instanceof AnonymousNotifiable) {
            return false;
        }

        foreach ($notifiable->routes as $route) {
            // A mail route can also be a list of addresses or [address => name].
            $candidates = is_array($route) ? [...array_keys($route), ...array_values($route)] : [$route];

            foreach ($candidates as $candidate) {
                if (is_string($candidate) && trim($candidate) === $this->identifier) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function user(): object
    {
        if (app()->bound('filament-action-otp.user')) {
            $user = app('filament-action-otp.user')();
        } else {
            $user = auth()->guard()->user() ?? self::panelUser();
        }

        if (! is_object($user)) {
            throw new LogicException('requiresOtp() needs a logged-in user. Set one with FilamentActionOtp::userUsing().');
        }

        return $user;
    }

    /**
     * The panel guard can differ from the default guard.
     */
    private static function panelUser(): ?object
    {
        if (self::panelId() === null) {
            return null;
        }

        $user = Filament::auth()->user();

        return is_object($user) ? $user : null;
    }

    /**
     * The current Filament panel, if any. filament/filament is optional, so
     * the facade is checked by name first.
     */
    private static function panelId(): ?string
    {
        if (! class_exists('Filament\\Facades\\Filament') || ! app()->bound('filament')) {
            return null;
        }

        return Filament::getCurrentPanel()?->getId();
    }

    private static function identifier(object $user): string
    {
        if (app()->bound('filament-action-otp.identifier')) {
            $identifier = app('filament-action-otp.identifier')($user);
        } elseif (method_exists($user, 'getEmailForVerification')) {
            $identifier = $user->getEmailForVerification();
        } elseif (method_exists($user, 'getAuthIdentifier')) {
            $identifier = $user->getAuthIdentifier();
        } else {
            $identifier = null;
        }

        if ((! is_string($identifier) && ! is_int($identifier)) || trim((string) $identifier) === '') {
            throw new LogicException('Could not resolve an OTP identifier for the user. Call FilamentActionOtp::identifyUsing().');
        }

        return trim((string) $identifier);
    }

    /**
     * @param  Model|array<string, mixed>|null  $record
     */
    private static function recordKey(Model|array|null $record): ?string
    {
        if ($record instanceof Model) {
            $key = $record->getKey();

            return $key === null ? null : (string) $key;
        }

        return $record === null ? null : sha1((string) json_encode($record));
    }
}
