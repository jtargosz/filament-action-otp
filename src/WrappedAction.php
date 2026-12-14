<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use LogicException;
use ReflectionFunction;

/**
 * The original closures of one action and the wrappers that replaced them.
 * Clones of the action share this state.
 *
 * @internal
 */
final class WrappedAction
{
    public ?Closure $mount = null;

    public ?Closure $schema = null;

    public ?Closure $action = null;

    /**
     * Set only for a condition closure, see RequireOtp.
     */
    public ?Closure $before = null;

    /**
     * Set when requiresOtp() turned the modal into a confirmation.
     */
    public ?Closure $confirmation = null;

    /**
     * @param  array<mixed>|Closure|null  $originalSchema
     * @param  Closure|null  $rawMount  the action's own mountUsing(), null when it had none
     */
    public function __construct(
        public readonly Closure $originalAction,
        public readonly array|Closure|null $originalSchema,
        public readonly Closure $originalMount,
        public readonly ?int $rememberFor,
        public readonly bool|Closure $when = true,
        public readonly ?Closure $originalBefore = null,
        public readonly ?Closure $rawMount = null,
    ) {}

    /**
     * The state behind one of the wrappers, or null for any other value. The
     * wrappers capture the state, so nothing has to be kept in a registry.
     */
    public static function of(mixed $closure): ?self
    {
        if (! $closure instanceof Closure) {
            return null;
        }

        $state = (new ReflectionFunction($closure))->getStaticVariables()['state'] ?? null;

        if (! $state instanceof self) {
            return null;
        }

        return in_array($closure, [$state->mount, $state->schema, $state->action, $state->before], true) ? $state : null;
    }

    /**
     * A later action(), schema(), mountUsing() or before() would drop the code check.
     */
    public function assertIntact(Action $action): void
    {
        $current = ActionInternals::read($action);

        if (
            $current['action'] !== $this->action
            || $current['schema'] !== $this->schema
            || $current['mount'] !== $this->mount
            || ($this->before !== null && $current['before'] !== $this->before)
        ) {
            throw new LogicException("Call requiresOtp() last in the action chain of [{$action->getName()}]: action(), schema(), mountUsing() and before() after it replace the code check. With ActionOtpPlugin::protect(), add ->requiresOtp() at the end of this chain.");
        }
    }
}
