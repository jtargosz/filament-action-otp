<?php

namespace Jtargosz\FilamentActionOtp\PHPStan;

use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\PassedByReference;
use PHPStan\Type\Type;

/**
 * An optional parameter of requiresOtp(), passed by value.
 *
 * @internal
 */
final class RequiresOtpParameter implements ParameterReflection
{
    public function __construct(
        private readonly string $name,
        private readonly Type $type,
        private readonly Type $defaultValue,
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function isOptional(): bool
    {
        return true;
    }

    public function getType(): Type
    {
        return $this->type;
    }

    public function passedByReference(): PassedByReference
    {
        return PassedByReference::createNo();
    }

    public function isVariadic(): bool
    {
        return false;
    }

    public function getDefaultValue(): Type
    {
        return $this->defaultValue;
    }
}
