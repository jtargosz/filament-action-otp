<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Pages\Page;
use Jtargosz\FilamentActionOtp\RequiresOtpConfirmation;

/**
 * A protected page with its own, shorter timeout.
 */
class SecretPage extends Page
{
    use RequiresOtpConfirmation;

    protected static ?int $otpConfirmationTimeout = 60;
}
