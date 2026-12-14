<?php

namespace Jtargosz\FilamentActionOtp\PHPStan;

use Filament\Actions\Action;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;

/**
 * Tells PHPStan about the requiresOtp() macro of Filament actions, with its
 * real parameters and the class it was called on as the return type.
 * Registered by extension.neon.
 */
final class RequiresOtpMethodExtension implements MethodsClassReflectionExtension
{
    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        // getParentClassesNames() exists in PHPStan 1.x and 2.x alike.
        return $methodName === 'requiresOtp'
            && ($classReflection->getName() === Action::class || in_array(Action::class, $classReflection->getParentClassesNames(), true));
    }

    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        return new RequiresOtpMethodReflection($classReflection);
    }
}
