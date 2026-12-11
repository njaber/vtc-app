<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\TwoFactor\BackupCodes;
use PHPUnit\Framework\TestCase;

final class TwoFactorTest extends TestCase
{
    public function testBackupCodesAreSingleUseAndStoredHashed(): void
    {
        $codes = BackupCodes::generate();
        self::assertCount(BackupCodes::COUNT, array_unique($codes));
        self::assertMatchesRegularExpression('/^[0-9a-f]{4}-[0-9a-f]{4}$/', $codes[0]);

        $user = new User('a@test.local');
        $user->enableTwoFactor('JBSWY3DPEHPK3PXP', BackupCodes::hashAll($codes), new \DateTimeImmutable());

        self::assertTrue($user->isTotpAuthenticationEnabled());
        self::assertTrue($user->isBackupCode(strtoupper(str_replace('-', ' ', $codes[2]))));
        $user->invalidateBackupCode($codes[2]);
        self::assertFalse($user->isBackupCode($codes[2]));
        self::assertSame(BackupCodes::COUNT - 1, $user->countBackupCodes());
        self::assertStringNotContainsString($codes[0], serialize($user));
    }

    public function testDisablingForgetsTheSecret(): void
    {
        $user = new User('a@test.local');
        self::assertNull($user->getTotpAuthenticationConfiguration());

        $user->enableTwoFactor('JBSWY3DPEHPK3PXP', [], new \DateTimeImmutable());
        self::assertSame('JBSWY3DPEHPK3PXP', $user->getTotpAuthenticationConfiguration()?->getSecret());

        $user->disableTwoFactor();
        self::assertFalse($user->isTotpAuthenticationEnabled());
        self::assertNull($user->getTwoFactorEnabledAt());

        $this->expectException(\LogicException::class);
        $user->replaceBackupCodes([]);
    }
}
