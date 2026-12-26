<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * A person picker prints names for a plain account and keeps the form's own label (name and address) for the
 * manager scope. The rule sits on EntityType over User, so every picker follows it, whatever label it builds.
 */
final class UserPickerShowsOnlyNamesTest extends KernelTestCase
{
    #[Test]
    public function aPlainAccountSeesNamesOnlyAManagerSeesTheFormsLabel(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $tenant = (new Tenant())->setName('UPN ' . $id)->setCode('upn_' . $id);
        $em->persist($tenant);
        $person = (new User())->setEmail('upn-' . $id . '@example.test')->setFirstName('Nora')->setLastName('Namen')
            ->setRoles(['ROLE_USER'])->setPassword('hashed')->setTenant($tenant)->setIsActive(true);
        $em->persist($person);
        $em->flush();

        foreach (['ROLE_USER' => false, 'ROLE_AUDITOR' => false, 'ROLE_MANAGER' => true] as $role => $showsAddress) {
            $viewer = (new User())->setRoles([$role]);
            static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($viewer, 'main', $viewer->getRoles()));
            $view = static::getContainer()->get(FormFactoryInterface::class)->createBuilder(\Symfony\Component\Form\Extension\Core\Type\FormType::class, null, ['csrf_protection' => false])
                ->add('who', EntityType::class, [
                    'class' => User::class,
                    'choices' => [$person],
                    'choice_label' => static fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                ])->getForm()->createView();
            $labels = array_map(static fn ($choice): string => (string) $choice->label, $view['who']->vars['choices']);
            self::assertSame(['Nora Namen' . ($showsAddress ? ' (upn-' . $id . '@example.test)' : '')], array_values($labels), $role);
        }
    }
}
