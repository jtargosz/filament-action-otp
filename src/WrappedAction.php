<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use LogicException;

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
     * @param  array<mixed>|Closure|null  $originalSchema
     */
    public function __construct(
        public readonly Closure $originalAction,
        public readonly array|Closure|null $originalSchema,
        public readonly Closure $originalMount,
        public readonly ?int $rememberFor,
    ) {}

    /**
     * A later action(), schema() or mountUsing() would drop the code check.
     */
    public function assertIntact(Action $action): void
    {
        $current = ActionInternals::read($action);

        if ($current['action'] !== $this->action || $current['schema'] !== $this->schema || $current['mount'] !== $this->mount) {
            throw new LogicException("Call requiresOtp() last in the action chain of [{$action->getName()}]: action(), schema() and mountUsing() after it replace the code check.");
        }
    }
}
