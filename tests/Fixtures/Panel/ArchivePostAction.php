<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\DeleteAction;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;

/**
 * A subclass that sets its own action() in setUp().
 */
class ArchivePostAction extends DeleteAction
{
    public static function getDefaultName(): ?string
    {
        return 'archiveSubclass';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->action(fn (Post $record) => $record->update(['title' => 'Archived by subclass']));
    }
}
