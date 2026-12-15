<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\DeleteAction;

/**
 * A subclass that asks for a code on every call, whatever protect() says.
 */
class StrictDeleteAction extends DeleteAction
{
    public static function getDefaultName(): ?string
    {
        return 'strictDelete';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresOtp();
    }
}
