<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;

/**
 * Reads the raw closures Filament keeps on an action. getSchema() and
 * getMountUsing() resolve defaults, but wrapping needs the values as set.
 * Kept in one place because the property names are Filament internals
 * (the same in Filament 4 and 5).
 *
 * @internal
 */
final class ActionInternals
{
    /**
     * @return array{action: mixed, schema: mixed, mount: mixed, confirmation: mixed, before: mixed}
     */
    public static function read(Action $action): array
    {
        /** @var Closure(Action): array{action: mixed, schema: mixed, mount: mixed, confirmation: mixed, before: mixed} $reader */
        $reader = Closure::bind(static fn (Action $action): array => [
            'action' => $action->action,
            'schema' => $action->schema,
            'mount' => $action->mountUsing,
            'confirmation' => $action->isConfirmationRequired,
            'before' => $action->before,
        ], null, Action::class);

        return $reader($action);
    }
}
