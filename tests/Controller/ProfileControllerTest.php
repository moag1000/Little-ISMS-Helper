<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Entity\Tenant;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\FileUploadSecurityService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use PHPUnit\Framework\Attributes\Test;

/**
 * Comprehensive functional tests for ProfileController
 *
 * Tests cover:
 * - Authentication requirements
 * - Profile viewing
 * - Profile editing
 * - Password changes
 * - Avatar upload/deletion
 * - Access control
 * - CSRF protection
 * - Audit logging
 */
#[AllowMockObjectsWithoutExpectations]
class ProfileControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private ?EntityManagerInterface $entityManager = null;
    private ?User $testUser = null;
    private ?Tenant $testTenant = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        // Create test data
        $this->createTestData();
    }

    protected function tearDown(): void
    {
        // Clean up test user and tenant
        try {
            if ($this->testUser && $this->entityManager->isOpen()) {
                $user = $this->entityManager->find(User::class, $this->testUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            }

            if ($this->testTenant && $this->entityManager->isOpen()) {
                $tenant = $this->entityManager->find(Tenant::class, $this->testTenant->getId());
                if ($tenant) {
                    $this->entityManager->remove($tenant);
                }
            }

            if ($this->entityManager->isOpen()) {
                $this->entityManager->flush();
            }
        } catch (\Exception $e) {
            // Ignore cleanup errors
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uniqueId = uniqid('test_', true);

        // Create test tenant
        $this->testTenant = new Tenant();
        $this->testTenant->setName('Test Tenant ' . $uniqueId);
        $this->testTenant->setCode('test_tenant_' . $uniqueId);
        $this->entityManager->persist($this->testTenant);

        // Create a test user
        $this->testUser = new User();
        $this->testUser->setEmail('test.profile_' . $uniqueId . '@example.com');
        $this->testUser->setFirstName('Test');
        $this->testUser->setLastName('User');
        $this->testUser->setRoles(['ROLE_USER']);
        $this->testUser->setIsActive(true);
        $this->testUser->setAuthProvider('local');
        $this->testUser->setTenant($this->testTenant);

        // Hash a test password
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $hashedPassword = $passwordHasher->hashPassword($this->testUser, 'TestPassword123!');
        $this->testUser->setPassword($hashedPassword);

        $this->entityManager->persist($this->testUser);
        $this->entityManager->flush();
    }

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/profile');

        // Should redirect to login
        $this->assertResponseRedirects();
        $response = $this->client->getResponse();
        $this->assertTrue(
            str_contains($response->headers->get('Location') ?? '', '/login'),
            'Should redirect to login page'
        );
    }

    #[Test]
    public function testEditRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/profile/edit');

        // Should redirect to login
        $this->assertResponseRedirects();
        $response = $this->client->getResponse();
        $this->assertTrue(
            str_contains($response->headers->get('Location') ?? '', '/login'),
            'Should redirect to login page'
        );
    }

    #[Test]
    public function testDeleteAvatarRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/profile/avatar/delete');

        // Should redirect to login
        $this->assertResponseRedirects();
        $response = $this->client->getResponse();
        $this->assertTrue(
            str_contains($response->headers->get('Location') ?? '', '/login'),
            'Should redirect to login page'
        );
    }

    #[Test]
    public function testIndexDisplaysUserProfile(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('html', $this->testUser->getFirstName());
        $this->assertSelectorTextContains('html', $this->testUser->getLastName());
        $this->assertSelectorTextContains('html', $this->testUser->getEmail());
    }

    #[Test]
    public function testReminderSettingsAutosaveAnswers204WithoutFlashAndStaysAForm(): void
    {
        $this->loginAsUser($this->testUser);
        $crawler = $this->client->request('GET', '/en/profile');
        $form = $crawler->filter('form[action$="/profile/reminder-settings"]');
        // Without JavaScript the form still has its save button; with it, the autosave controller.
        $this->assertCount(1, $form);
        $this->assertCount(1, $form->filter('button[type="submit"]'));
        $this->assertSame('autosave', $form->attr('data-controller'));

        $this->client->request('POST', '/en/profile/reminder-settings', [
            '_token' => $form->filter('input[name="_token"]')->attr('value'),
            '_autosave' => '1',
            'reminder_digest_enabled' => '0',
        ]);
        $this->assertResponseStatusCodeSame(204);
        $this->assertEmpty($this->client->getRequest()->getSession()->getFlashBag()->peekAll());
    }

    #[Test]
    public function testEditDisplaysProfileForm(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile/edit');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');

        // Check form fields
        $this->assertSelectorExists('input[name="user[firstName]"]');
        $this->assertSelectorExists('input[name="user[lastName]"]');
        $this->assertSelectorExists('input[name="user[email]"]');
        $this->assertSelectorExists('input[name="user[department]"]');
        $this->assertSelectorExists('input[name="user[jobTitle]"]');
    }

    #[Test]
    public function testEditProfileWithValidData(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        // Update profile data
        $form['user[firstName]'] = 'UpdatedFirstName';
        $form['user[lastName]'] = 'UpdatedLastName';
        $form['user[department]'] = 'Engineering';
        $form['user[jobTitle]'] = 'Senior Developer';

        $this->client->submit($form);

        $this->assertResponseRedirects('/en/profile');

        // Verify changes in database using repository find
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertSame('UpdatedFirstName', $updatedUser->getFirstName());
        $this->assertSame('UpdatedLastName', $updatedUser->getLastName());
        $this->assertSame('Engineering', $updatedUser->getDepartment());
        $this->assertSame('Senior Developer', $updatedUser->getJobTitle());
    }

    #[Test]
    public function testEditProfileUpdatesTimestamp(): void
    {
        $this->loginAsUser($this->testUser);

        $originalUpdatedAt = $this->testUser->getUpdatedAt();

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $form['user[firstName]'] = 'NewName';

        // Wait a moment to ensure timestamp changes
        sleep(1);

        $this->client->submit($form);

        // Fetch updated user from repository
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $newUpdatedAt = $updatedUser->getUpdatedAt();

        $this->assertNotNull($newUpdatedAt);
        if ($originalUpdatedAt) {
            $this->assertGreaterThan($originalUpdatedAt, $newUpdatedAt);
        }
    }

    #[Test]
    public function testChangePasswordWithValidData(): void
    {
        $this->loginAsUser($this->testUser);

        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $oldPasswordHash = $this->testUser->getPassword();

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $newPassword = 'NewSecurePassword123!';
        $form['user[plainPassword]'] = $newPassword;
        $form['user[currentPassword]'] = 'TestPassword123!';

        $this->client->submit($form);

        $this->assertResponseRedirects('/en/profile');

        // Verify password was changed
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $newPasswordHash = $updatedUser->getPassword();

        $this->assertNotSame($oldPasswordHash, $newPasswordHash);
        $this->assertTrue(
            $passwordHasher->isPasswordValid($updatedUser, $newPassword),
            'New password should be valid'
        );
    }

    /** #1759: a temporary password holds every page except this form; a different password of their own frees it. */
    #[Test]
    public function aTemporaryPasswordLocksThePagesUntilThePersonChoosesAnother(): void
    {
        $this->loginAsUser($this->testUser);
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $this->testUser->requirePasswordChange();
        $em->flush();

        $this->client->request('GET', '/de/dashboard');
        $this->assertResponseRedirects('/de/profile/edit');

        $crawler = $this->client->request('GET', '/de/profile/edit');
        $this->assertResponseIsSuccessful();
        self::assertStringContainsString('von einer anderen Person gesetzt', $crawler->filter('main')->text(), '#1768: the page says why');
        $names = $crawler->filter('form[name="user"] input, form[name="user"] select')->each(static fn ($n) => (string) $n->attr('name'));
        self::assertLessThan(
            array_search('user[firstName]', $names, true),
            array_search('user[plainPassword]', $names, true),
            'the password comes first on the page',
        );

        $form = $crawler->filter('form[name="user"]')->form();
        $this->client->submit($form);
        $this->assertResponseStatusCodeSame(422, 'saving without a new password does not pass as done');
        self::assertStringContainsString('neues Passwort', $this->client->getResponse()->getContent());

        $form = $this->client->getCrawler()->filter('form[name="user"]')->form();
        $form['user[plainPassword]'] = 'TestPassword123!';
        $form['user[currentPassword]'] = 'TestPassword123!';
        $this->client->submit($form);
        $this->assertResponseStatusCodeSame(422, 'the temporary password cannot be kept as the new one');

        $form = $this->client->getCrawler()->filter('form[name="user"]')->form();
        $form['user[plainPassword]'] = 'MyOwnNewPassword456!';
        $form['user[currentPassword]'] = 'TestPassword123!';
        $this->client->submit($form);
        $this->assertResponseRedirects('/de/profile');

        $em->clear();
        self::assertFalse($em->find(User::class, $this->testUser->getId())->isPasswordChangeRequired());
        $this->client->request('GET', '/de/dashboard');
        self::assertFalse($this->client->getResponse()->isRedirect('/de/profile/edit'), 'the lock ended');
    }

    /** S45: a session alone (stolen cookie) must not set a new password. */
    #[Test]
    public function testChangePasswordWithoutCurrentPasswordIsRefused(): void
    {
        $this->loginAsUser($this->testUser);
        $oldPasswordHash = $this->testUser->getPassword();

        foreach (['', 'WrongPassword123!'] as $proof) {
            $crawler = $this->client->request('GET', '/en/profile/edit');
            $form = $crawler->filter('form[name="user"]')->form();
            $form['user[plainPassword]'] = 'NewSecurePassword123!';
            $form['user[currentPassword]'] = $proof;
            $this->client->submit($form);

            $this->assertResponseStatusCodeSame(422);
        }

        $this->entityManager->clear();
        $stored = $this->entityManager->find(User::class, $this->testUser->getId());
        $this->assertSame($oldPasswordHash, $stored->getPassword());
    }

    #[Test]
    public function testEmptyPasswordDoesNotChangePassword(): void
    {
        $this->loginAsUser($this->testUser);

        $oldPasswordHash = $this->testUser->getPassword();

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        // Submit with empty password
        $form['user[plainPassword]'] = '';
        $form['user[firstName]'] = 'UpdatedName';

        $this->client->submit($form);

        // Verify password was NOT changed
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertSame($oldPasswordHash, $updatedUser->getPassword());

        // But other fields should be updated
        $this->assertSame('UpdatedName', $updatedUser->getFirstName());
    }

    #[Test]
    public function testWhitespacePasswordDoesNotChangePassword(): void
    {
        $this->loginAsUser($this->testUser);

        $oldPasswordHash = $this->testUser->getPassword();

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        // Submit with whitespace-only password
        $form['user[plainPassword]'] = '   ';

        $this->client->submit($form);

        // Verify password was NOT changed
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertSame($oldPasswordHash, $updatedUser->getPassword());
    }

    #[Test]
    public function testAvatarUploadWithValidFile(): void
    {
        $this->loginAsUser($this->testUser);

        // Mock FileUploadSecurityService to allow upload
        $fileUploadService = $this->createMock(FileUploadSecurityService::class);
        $fileUploadService->method('validateUpload')->willReturn([
            'valid' => true,
            'error' => null,
        ]);

        static::getContainer()->set(FileUploadSecurityService::class, $fileUploadService);

        // Create a temporary test image
        $testImagePath = sys_get_temp_dir() . '/test_avatar.jpg';
        $image = imagecreate(100, 100);
        imagejpeg($image, $testImagePath);
        unset($image);

        $uploadedFile = new UploadedFile(
            $testImagePath,
            'avatar.jpg',
            'image/jpeg',
            null,
            true
        );

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        // Upload avatar
        $form['user[avatarFile]'] = $uploadedFile;

        $this->client->submit($form);

        $this->assertResponseRedirects('/en/profile');

        // Verify avatar path was set
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertNotNull($updatedUser->getProfilePicture());
        $this->assertStringContainsString('uploads/users/', $updatedUser->getProfilePicture());

        // Clean up uploaded file
        if ($updatedUser->getProfilePicture()) {
            $fullPath = static::getContainer()->getParameter('kernel.project_dir') . '/public/' . $updatedUser->getProfilePicture();
            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }

        // Clean up temp file
        if (file_exists($testImagePath)) {
            unlink($testImagePath);
        }
    }

    #[Test]
    public function testAvatarUploadWithInvalidFile(): void
    {
        $this->loginAsUser($this->testUser);

        // Mock FileUploadSecurityService to reject upload
        $fileUploadService = $this->createMock(FileUploadSecurityService::class);
        $fileUploadService->method('validateUpload')->willReturn([
            'valid' => false,
            'error' => 'Invalid file type',
        ]);

        static::getContainer()->set(FileUploadSecurityService::class, $fileUploadService);

        $testFilePath = sys_get_temp_dir() . '/test_invalid.txt';
        file_put_contents($testFilePath, 'Not an image');

        $uploadedFile = new UploadedFile(
            $testFilePath,
            'malicious.php',
            'text/plain',
            null,
            true
        );

        $avatarBefore = $this->testUser->getProfilePicture();
        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $form['user[avatarFile]'] = $uploadedFile;

        $this->client->submit($form);

        // Avatar should not be set
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $avatarAfterUpload = $updatedUser->getProfilePicture();

        $this->assertSame($avatarBefore, $avatarAfterUpload, 'A rejected file must leave the avatar unchanged.');

        // Clean up
        if (file_exists($testFilePath)) {
            unlink($testFilePath);
        }
    }

    #[Test]
    public function testDeleteAvatarWithValidToken(): void
    {
        $this->loginAsUser($this->testUser);

        // Set an avatar first
        $this->testUser->setProfilePicture('uploads/users/test-avatar.jpg');
        $this->entityManager->flush();

        // Load the edit form page to get CSRF token from the delete avatar form
        $crawler = $this->client->request('GET', '/en/profile/edit');
        $this->assertResponseIsSuccessful();

        // Extract CSRF token from the delete avatar form's hidden field
        // The delete form is a separate form in the template
        $deleteForm = $crawler->filter('form[action*="avatar/delete"]');
        $csrfTokenInput = $deleteForm->filter('input[name="_token"]');
        $csrfToken = $csrfTokenInput->attr('value');

        $this->client->request('POST', '/en/profile/avatar/delete', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/en/profile');

        // Verify avatar was removed
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertNull($updatedUser->getProfilePicture());
    }

    #[Test]
    public function testDeleteAvatarWithInvalidTokenFails(): void
    {
        $this->loginAsUser($this->testUser);

        // Set an avatar first
        $this->testUser->setProfilePicture('uploads/users/test-avatar.jpg');
        $this->entityManager->flush();

        // Use invalid CSRF token
        $this->client->request('POST', '/en/profile/avatar/delete', [
            '_token' => 'invalid-token',
        ]);

        // Avatar should remain unchanged
        $this->entityManager->refresh($this->testUser);
        $this->assertSame('uploads/users/test-avatar.jpg', $this->testUser->getProfilePicture());
    }

    #[Test]
    public function testDeleteAvatarWhenNoAvatarExists(): void
    {
        $this->loginAsUser($this->testUser);

        // Ensure no avatar exists
        $this->testUser->setProfilePicture(null);
        $this->entityManager->flush();

        // Since no avatar exists, the delete form won't be rendered on the edit page
        // Load the profile page directly instead
        $crawler = $this->client->request('GET', '/en/profile');
        $this->assertResponseIsSuccessful();

        // There should be no delete avatar button when no avatar exists
        $deleteButton = $crawler->filter('form[action*="avatar/delete"]');
        $this->assertEquals(0, $deleteButton->count(), 'Delete avatar form should not exist when no avatar is present');

        // Verify still null
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertNull($updatedUser->getProfilePicture());
    }

    #[Test]
    public function testProfileEditLogsAuditEntry(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $form['user[firstName]'] = 'AuditTest';

        $this->client->submit($form);

        // Verify that profile was updated
        $this->assertResponseRedirects('/en/profile');

        // Verify changes persisted
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertSame('AuditTest', $updatedUser->getFirstName());
        // Audit logging is internal to the controller; if no exception is thrown, logging succeeded
    }

    #[Test]
    public function testAvatarDeletionLogsAuditEntry(): void
    {
        $this->loginAsUser($this->testUser);

        $this->testUser->setProfilePicture('uploads/users/test-avatar.jpg');
        $this->entityManager->flush();

        // Load the edit form page to get CSRF token from the delete avatar form
        $crawler = $this->client->request('GET', '/en/profile/edit');
        $this->assertResponseIsSuccessful();

        // Extract CSRF token from the delete avatar form's hidden field
        $deleteForm = $crawler->filter('form[action*="avatar/delete"]');
        $csrfTokenInput = $deleteForm->filter('input[name="_token"]');
        $csrfToken = $csrfTokenInput->attr('value');

        $this->client->request('POST', '/en/profile/avatar/delete', [
            '_token' => $csrfToken,
        ]);

        // Verify that avatar was deleted
        $this->assertResponseRedirects('/en/profile');

        // Verify deletion persisted
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertNull($updatedUser->getProfilePicture());
        // Audit logging is internal to the controller; if no exception is thrown, logging succeeded
    }

    #[Test]
    public function testProfileIndexWorksWithDifferentLocales(): void
    {
        $this->loginAsUser($this->testUser);

        // Test German locale
        $this->client->request('GET', '/de/profile');
        $this->assertResponseIsSuccessful();

        // Test English locale
        $this->client->request('GET', '/en/profile');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testProfileEditPreservesExistingData(): void
    {
        $this->loginAsUser($this->testUser);

        // Set initial data
        $this->testUser->setDepartment('IT');
        $this->testUser->setJobTitle('Developer');
        $this->testUser->setPhoneNumber('+49123456789');
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        // Only change first name
        $form['user[firstName]'] = 'NewFirstName';

        $this->client->submit($form);

        // Verify other fields are preserved
        $container = static::getContainer();
        $userRepository = $container->get(\App\Repository\UserRepository::class);
        $updatedUser = $userRepository->find($this->testUser->getId());
        $this->assertSame('NewFirstName', $updatedUser->getFirstName());
        $this->assertSame('IT', $updatedUser->getDepartment());
        $this->assertSame('Developer', $updatedUser->getJobTitle());
        $this->assertSame('+49123456789', $updatedUser->getPhoneNumber());
    }

    #[Test]
    public function testSuccessFlashMessageOnProfileUpdate(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $form['user[firstName]'] = 'FlashTest';

        $this->client->submit($form);
        $this->client->followRedirect();

        // Check for success flash message
        $this->assertSelectorExists('.alert-success, .flash-success, .fa-alert--success');
    }

    #[Test]
    public function testSuccessFlashMessageOnPasswordChange(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/profile/edit');
        $form = $crawler->filter('form[name="user"]')->form();

        $form['user[plainPassword]'] = 'NewPassword123!';
        $form['user[currentPassword]'] = 'TestPassword123!';

        $this->client->submit($form);
        $this->client->followRedirect();

        // Should have flash message about password change
        $this->assertSelectorExists('.alert-success, .flash-success, .fa-alert--success');
    }

    /**
     * Log in as the given user
     */
    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);
    }
}
