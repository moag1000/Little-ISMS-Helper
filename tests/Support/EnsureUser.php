<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A test that needs "a user with role X" creates it. Looking one up in the test database made the test depend
 * on what other test classes had left behind: alone, or in another shard, it skipped silently.
 */
final class EnsureUser
{
    /** @param list<string> $roles */
    public static function with(EntityManagerInterface $em, array $roles = ['ROLE_USER']): User
    {
        $uid = str_replace('.', '', uniqid('eu', true));
        $tenant = (new Tenant())->setName('EnsureUser ' . $uid)->setCode('eu_' . $uid);
        $em->persist($tenant);
        $user = (new User())->setEmail('eu_' . $uid . '@example.com')->setFirstName('Test')->setLastName('User')
            ->setRoles($roles)->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
