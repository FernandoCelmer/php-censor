<?php

declare(strict_types=1);

namespace PHPCensor\Model;

use Override;
use PHPCensor\Model\Base\Secret as BaseSecret;
use PHPCensor\Security\SecretCipher;

/**
 * @author Dmitry Khomutov <poisoncorpsee@gmail.com>
 */
class Secret extends BaseSecret
{
    final public const string SECRET_NAME_PATTERN = '^[-_\w\d]+$';

    #[Override]
    public function getValue(): ?string
    {
        $value = parent::getValue();

        return null === $value ? null : SecretCipher::fromEnvironment()->decrypt($value);
    }

    #[Override]
    public function setValue(string $value): bool
    {
        return parent::setValue(SecretCipher::fromEnvironment()->encrypt($value));
    }

    public function isStoredEncrypted(): bool
    {
        return SecretCipher::isEncrypted((string) parent::getValue());
    }
}
