<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Form\Extension\DataCollector\FormDataCollector;

/**
 * A form template that ends with `render_rest: false` must still put every field of its form type on the page:
 * a field that is defined but not printed is submitted empty, and the stored value is wiped without a word on every
 * save (#1667: the access expiry of an account became "unlimited", the LEI of an organisation vanished).
 */
final class FormsRenderEveryFieldTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                }
                $this->em->flush();
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function theAccountAndOrganisationFormsPrintEveryFieldTheyDefine(): void
    {
        $uid = substr(md5(uniqid('', true)), 0, 10);
        $tenant = (new Tenant())->setName('Forms ' . $uid)->setCode('frm_' . $uid);
        $this->em->persist($tenant);
        $admin = (new User())->setEmail('frm_' . $uid . '@example.test')->setFirstName('Ada')->setLastName('Min')
            ->setRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($admin);
        $this->em->flush();
        $this->created = [$tenant, $admin];
        $this->client->loginUser($admin);

        $pages = [
            'account' => '/en/admin/users/' . $admin->getId() . '/edit',
            'organisation' => '/en/admin/tenants/' . $tenant->getId() . '/edit',
            'new account' => '/en/admin/users/new',
            'new organisation' => '/en/admin/tenants/new',
        ];
        foreach ($pages as $label => $url) {
            $this->client->enableProfiler();
            $crawler = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($label);
            $profile = $this->client->getProfile();
            self::assertNotFalse($profile, 'the form collector needs the profiler');
            /** @var FormDataCollector $collector */
            $collector = $profile->getCollector('form');
            $missing = [];
            foreach ($collector->getData()['forms'] ?? [] as $name => $form) {
                $printed = $crawler->filter('[name^="' . $name . '["]')->each(static function ($n): string {
                    preg_match('/^[^\[]+\[([^\]]+)\]/', (string) $n->attr('name'), $m);

                    return $m[1] ?? '';
                });
                $children = $form['children'] ?? [];
                $fields = [];
                foreach ($children as $field => $_) {
                    $fields[] = (string) $field;
                }
                foreach ($fields as $field) {
                    if ($field !== '_token' && !in_array($field, $printed, true) && $crawler->filter('[id="' . $name . '_' . $field . '"]')->count() === 0) {
                        $missing[] = $name . '.' . $field;
                    }
                }
            }
            self::assertSame([], $missing, $label . ': defined but not printed, a save would wipe them (#1667)');
        }
    }
}
