<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use ReflectionFunction;

/**
 * Marks an action that asked for no code with requiresOtp(when: false), so
 * ActionOtpPlugin::protect() leaves it alone. The marker passes every call
 * on to the original action closure.
 *
 * @internal
 */
final class OptOut
{
    private function __construct(public readonly Closure $original) {}

    public static function wrap(Closure $original): Closure
    {
        $optOut = new self($original);

        return static fn (Action $action, ?Schema $schema = null): mixed => $action->evaluate($optOut->original, ['form' => $schema, 'schema' => $schema]);
    }

    /**
     * The original action closure behind a marker, or null for any other value.
     */
    public static function of(mixed $closure): ?Closure
    {
        if (! $closure instanceof Closure) {
            return null;
        }

        $optOut = (new ReflectionFunction($closure))->getStaticVariables()['optOut'] ?? null;

        return $optOut instanceof self ? $optOut->original : null;
    }
}
