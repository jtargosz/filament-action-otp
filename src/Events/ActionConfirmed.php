<?php

namespace Jtargosz\FilamentActionOtp\Events;

use Illuminate\Queue\SerializesModels;

/**
 * A protected action passed the code check and is about to run, after a
 * correct code or within a remembered confirmation (rememberFor). Not
 * dispatched for a wrong code or for a call that needs no code (when).
 *
 * The values are plain, so queued listeners work. The user is restored from
 * the database when it is a model.
 */
final class ActionConfirmed
{
    use SerializesModels;

    /**
     * @param  object  $user  the user the code was sent to
     * @param  string  $identifier  the OTP identifier of the user, by default the email
     * @param  class-string  $livewire  the Livewire component of the action: page, table or relation manager
     * @param  string  $action  the name of the action, for example "delete"
     * @param  string|null  $recordKey  the record key of a record action, a hash for array records, null otherwise
     * @param  class-string|null  $model  the model class of the action, when it has one
     * @param  bool  $bulk  whether it is a bulk action on the selected records
     * @param  bool  $remembered  true when rememberFor skipped the code
     * @param  string  $purpose  the purpose the code was stored under, see FilamentActionOtp::purpose()
     * @param  'code'|'app'|null  $method  "code" for a sent code, "app" for a code of the authenticator app, null when rememberFor skipped the code
     */
    public function __construct(
        public readonly object $user,
        public readonly string $identifier,
        public readonly string $livewire,
        public readonly string $action,
        public readonly ?string $recordKey,
        public readonly ?string $model,
        public readonly bool $bulk,
        public readonly bool $remembered,
        public readonly string $purpose,
        public readonly ?string $method = null,
    ) {}
}
