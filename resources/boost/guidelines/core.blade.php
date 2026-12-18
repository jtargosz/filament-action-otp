## Filament Action OTP (jtargosz/filament-action-otp)

Adds `->requiresOtp()` to Filament 4 and 5 actions: the modal asks for a one-time code sent by mail or SMS, and the action runs only after the right code. The panel plugin `Jtargosz\FilamentActionOtp\ActionOtpPlugin` also protects pages and resources and can cover action classes for a whole panel. Built on `jtargosz/laravel-action-otp`.

### Rules

- Call `->requiresOtp()` last in the action chain. `action()`, `schema()` or `mountUsing()` after it, and `before()` with a `when` closure, throw a `LogicException` when the action opens.
- The action needs an `action()` closure, not a Livewire method name. Wizard actions are not supported.
- `rememberFor: 300` skips the code for that action for 300 seconds, per user, panel and session. Record, bulk and header actions are remembered separately.
- `when:` takes a bool or a closure with the action injections (`$record`, `$records`, `$data`, `$arguments`). `when: false` means no code.
- Pages, resources and `protect()` need `filament/filament` and `->plugin(ActionOtpPlugin::make())` in the panel.
- `protect()` covers only the listed classes and their subclasses. `DeleteBulkAction`, `ForceDeleteBulkAction` and `ExportBulkAction` extend `BulkAction`, so list them next to the record actions.
- Do not let `when:` depend only on `$arguments` or a hidden field: the browser controls them.
- In tests call `ActionOtp::fake('123456')` and pass `['otp_code' => '123456']` as the action data. For `protect()`, boot the panel first: `Filament::setCurrentPanel('admin'); Filament::bootCurrentPanel();`. For a protected page, pass the confirm page with `Livewire::test(ConfirmOtp::class)->call('sendCode')->fillForm(['code' => '123456'])->call('confirm')`.
- `ActionOtpPlugin::make()->authenticatorApp()` lets users with the authenticator app of the panel's multi-factor login (`->multiFactorAuthentication([AppAuthentication::make()])`, or Fortify two-factor) type its code instead of getting one. `FilamentActionOtp::authenticatorUsing(fn (User $user) => AuthenticatorApp::fortify($user))` does it outside panels. Never accept recovery codes there.
- The cache store must keep data between requests (file, database, redis), not array. With laravel-action-otp 2.5 or later, `php artisan action-otp:doctor` checks the setup.

### Examples

@verbatim
<code-snippet name="Require a code on table actions" lang="php">
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;

return $table
    ->headerActions([
        ExportAction::make()->exporter(CustomerExporter::class)->requiresOtp(),
    ])
    ->recordActions([
        DeleteAction::make()->requiresOtp(rememberFor: 300),
    ])
    ->toolbarActions([
        DeleteBulkAction::make()->requiresOtp(),
    ]);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="A custom action with a form" lang="php">
Action::make('refund')
    ->schema([TextInput::make('amount')->numeric()->required()])
    ->action(fn (Order $record, array $data) => $record->refund($data['amount']))
    ->requiresOtp(when: fn (array $data): bool => ($data['amount'] ?? 0) > 1000);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Ask only when a condition holds" lang="php">
DeleteAction::make()->requiresOtp(when: fn (Post $record): bool => $record->is_published);

DeleteBulkAction::make()->requiresOtp(when: fn (Collection $records): bool => $records->count() > 10);
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Panel plugin: every delete action and protected resources" lang="php">
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;
use Jtargosz\FilamentActionOtp\RequiresOtpConfirmation;

// PanelProvider
$panel->plugin(
    ActionOtpPlugin::make()
        // Bulk actions are separate classes, list them too.
        ->protect([DeleteAction::class, DeleteBulkAction::class, ForceDeleteAction::class, ForceDeleteBulkAction::class], rememberFor: 300)
        ->confirmationTimeout(600),
);

// Opening this resource asks for a code first
class PayoutResource extends Resource
{
    use RequiresOtpConfirmation;

    protected static ?int $otpConfirmationTimeout = 300;
}
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Audit log of confirmed actions" lang="php">
use Jtargosz\FilamentActionOtp\Events\ActionConfirmed;

Event::listen(function (ActionConfirmed $event): void {
    activity('otp')
        ->causedBy($event->user)
        ->withProperties(['action' => $event->action, 'model' => $event->model, 'record' => $event->recordKey])
        ->log("Confirmed {$event->action} with a one-time code");
});
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Testing with the fake" lang="php">
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;

ActionOtp::fake('123456');

Livewire::test(ListCustomers::class)
    ->callAction(TestAction::make('delete')->table($customer), ['otp_code' => '123456']);

ActionOtp::assertSent(OtpConfirmation::class);
$this->assertModelMissing($customer);
</code-snippet>
@endverbatim

Use `jtargosz/laravel-action-otp` directly for one-time codes outside Filament: registration, password reset, email change.
