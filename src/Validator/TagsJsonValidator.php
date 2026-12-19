<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class TagsJsonValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TagsJson) {
            throw new UnexpectedTypeException($constraint, TagsJson::class);
        }

        if (null === $value || '' === $value || $this->isTagList(json_decode((string) $value, true))) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ example }}', TagsJson::EXAMPLE)
            ->addViolation();
    }

    private function isTagList(mixed $decoded): bool
    {
        $tags = \is_array($decoded) ? $decoded['tags'] ?? null : null;

        return \is_array($tags) && $tags === array_filter($tags, \is_string(...));
    }
}
