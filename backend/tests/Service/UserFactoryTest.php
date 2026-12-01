<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final class UserFactoryTest extends KernelTestCase
{
    public function testCreatedUserHoldsAHashThatVerifiesAgainstThePlainPassword(): void
    {
        $user = $this->factory()->create('New@Example.com', 'correct horse');

        $hashers = self::getContainer()->get(PasswordHasherFactoryInterface::class);
        self::assertInstanceOf(PasswordHasherFactoryInterface::class, $hashers);
        $hasher = $hashers->getPasswordHasher(User::class);
        self::assertNotSame('correct horse', $user->getPassword());
        self::assertTrue($hasher->verify($user->getPassword(), 'correct horse'));
        self::assertFalse($hasher->verify($user->getPassword(), 'wrong'));
        self::assertSame('new@example.com', $user->getEmail());
    }

    public function testTwoUsersWithTheSamePasswordGetDifferentHashes(): void
    {
        $first = $this->factory()->create('a@example.com', 'same password');
        $second = $this->factory()->create('b@example.com', 'same password');

        self::assertNotSame($first->getPassword(), $second->getPassword());
    }

    private function factory(): UserFactory
    {
        $factory = self::getContainer()->get(UserFactory::class);
        self::assertInstanceOf(UserFactory::class, $factory);

        return $factory;
    }
}
