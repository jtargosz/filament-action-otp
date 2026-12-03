<?php

namespace Jtargosz\FilamentActionOtp;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Jtargosz\ActionOtp\Contracts\ManagesCodes;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use LogicException;

/**
 * Who gets the code and which purpose it is stored under, for one action
 * call. A record action gets its own purpose per record, so a code sent for
 * one record never runs the action on another.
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
    ) {}

    public static function for(Action $action): self
    {
        $user = self::user();
        $livewire = $action->getLivewire()::class;
        $name = (string) $action->getName();

        return new self(
            $user,
            self::identifier($user),
            FilamentActionOtp::purpose($livewire, $name, $action->isBulk() ? null : self::recordKey($action->getRecord())),
            FilamentActionOtp::purpose($livewire, $name),
        );
    }

    public function otp(): ManagesCodes
    {
        return ActionOtp::to($this->identifier)
            ->for($this->purpose)
            ->withChallenge($this->challenge());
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
        $pending = session(self::PENDING.sha1($this->purpose));

        if (! is_array($pending) || ! is_string($pending['challenge'] ?? null) || (int) ($pending['expires'] ?? 0) < Carbon::now()->unix()) {
            return null;
        }

        return $pending['challenge'];
    }

    public function rememberPending(string $challenge): void
    {
        $minutes = ActionPolicy::forClass(OtpConfirmation::class)->ttlMinutes;

        session()->put(self::PENDING.sha1($this->purpose), [
            'challenge' => $challenge,
            'expires' => Carbon::now()->addMinutes($minutes)->unix(),
        ]);
    }

    public function forgetPending(): void
    {
        session()->forget(self::PENDING.sha1($this->purpose));
    }

    public function isRemembered(?int $seconds): bool
    {
        if ($seconds === null || $seconds <= 0) {
            return false;
        }

        $confirmedAt = session(self::CONFIRMED.sha1($this->rememberPurpose));

        return is_int($confirmedAt) && Carbon::now()->unix() - $confirmedAt <= $seconds;
    }

    public function remember(): void
    {
        session()->put(self::CONFIRMED.sha1($this->rememberPurpose), Carbon::now()->unix());
    }

    /**
     * Masked destination for the modal, e.g. "j***@example.com". Null when the
     * identifier is not an email or phone number.
     */
    public function destination(): ?string
    {
        if (filter_var($this->identifier, FILTER_VALIDATE_EMAIL)) {
            [$local, $domain] = explode('@', $this->identifier, 2);

            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        if (preg_match('/^\+?[0-9 ()-]{7,}$/', $this->identifier)) {
            return '***'.substr(preg_replace('/\D/', '', $this->identifier) ?? '', -3);
        }

        return null;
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
     * The panel guard can differ from the default guard. filament/filament is
     * optional, so the facade is resolved by name.
     */
    private static function panelUser(): ?object
    {
        $facade = 'Filament\\Facades\\Filament';

        if (! class_exists($facade) || $facade::getCurrentPanel() === null) {
            return null;
        }

        $user = $facade::auth()->user();

        return is_object($user) ? $user : null;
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
