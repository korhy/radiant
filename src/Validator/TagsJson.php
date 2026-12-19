<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

final class TagsJson extends Constraint
{
    public const EXAMPLE = '{"tags": ["PHP", "Symfony"]}';

    public string $message = 'Format attendu : {{ example }}';
}
