<?php

namespace Jtargosz\FilamentActionOtp\Tests\Unit;

use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use PHPUnit\Framework\TestCase;

class PurposeTest extends TestCase
{
    public function test_record_bulk_and_other_actions_never_share_a_purpose(): void
    {
        $page = 'App\Filament\Pages\ManagePosts';

        $this->assertSame(
            [
                'filament:App\Filament\Pages\ManagePosts:delete',
                'filament:App\Filament\Pages\ManagePosts:delete:record:5',
                'filament:App\Filament\Pages\ManagePosts:delete:bulk',
                // A string record key that looks like the bulk marker.
                'filament:App\Filament\Pages\ManagePosts:delete:record:bulk',
            ],
            [
                FilamentActionOtp::purpose($page, 'delete'),
                FilamentActionOtp::purpose($page, 'delete', 5),
                FilamentActionOtp::purpose($page, 'delete', bulk: true),
                FilamentActionOtp::purpose($page, 'delete', 'bulk'),
            ],
        );

        $this->assertSame(FilamentActionOtp::purpose($page, 'delete', bulk: true), FilamentActionOtp::purpose($page, 'delete', 5, bulk: true));
    }
}
