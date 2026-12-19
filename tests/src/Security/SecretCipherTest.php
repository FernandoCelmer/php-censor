<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use Override;
use PHPCensor\ArrayConfiguration;
use PHPCensor\Common\Exception\RuntimeException;
use PHPCensor\DatabaseManager;
use PHPCensor\Model\Secret;
use PHPCensor\Security\SecretCipher;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\TestCase;

use function base64_decode;
use function putenv;
use function str_contains;

/**
 * @internal
 */
class SecretCipherTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        putenv(SecretCipher::KEY_ENV);
    }

    public function testEncryptsAndDecrypts(): void
    {
        $cipher = new SecretCipher(base64_decode(SecretCipher::generateKey(), true));
        $stored = $cipher->encrypt('s3cr3t-value');

        $this->assertTrue(SecretCipher::isEncrypted($stored));
        $this->assertFalse(str_contains($stored, 's3cr3t-value'));
        $this->assertSame('s3cr3t-value', $cipher->decrypt($stored));
    }

    public function testWithoutKeyValuesStayReadable(): void
    {
        $cipher = new SecretCipher(null);

        $this->assertSame('plain', $cipher->encrypt('plain'));
        $this->assertSame('plain', $cipher->decrypt('plain'));
    }

    public function testWrongKeyIsRejected(): void
    {
        $stored = new SecretCipher(base64_decode(SecretCipher::generateKey(), true))->encrypt('value');

        $this->expectException(RuntimeException::class);

        new SecretCipher(base64_decode(SecretCipher::generateKey(), true))->decrypt($stored);
    }

    public function testSecretModelStoresCiphertextWhenTheKeyIsSet(): void
    {
        putenv(SecretCipher::KEY_ENV . '=' . SecretCipher::generateKey());

        $storeRegistry = new StoreRegistry(new DatabaseManager(new ArrayConfiguration([])));
        $secret = new Secret($storeRegistry);
        $secret->setValue('token-value');

        $this->assertTrue($secret->isStoredEncrypted());
        $this->assertFalse(str_contains((string) $secret->getDataArray()['value'], 'token-value'));
        $this->assertSame('token-value', $secret->getValue());
    }

    public function testLegacyClearValueIsStillRead(): void
    {
        putenv(SecretCipher::KEY_ENV . '=' . SecretCipher::generateKey());

        $storeRegistry = new StoreRegistry(new DatabaseManager(new ArrayConfiguration([])));
        $secret = new Secret($storeRegistry, ['name' => 'legacy', 'value' => 'clear-value']);

        $this->assertFalse($secret->isStoredEncrypted());
        $this->assertSame('clear-value', $secret->getValue());
    }
}
