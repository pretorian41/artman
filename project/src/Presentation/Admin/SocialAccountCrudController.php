<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\Service\SocialAccountService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Connecting social networks via OAuth — one card per installed integration bundle.
 * The menu item leads to the "overview" page.
 *
 * Redirect URI to register in the platform's developer console:
 *   https://<domain>/admin/social-account/<integration key>/callback (instagram, pinterest)
 *
 * @extends AbstractCrudController<SocialAccount>
 */
final class SocialAccountCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    private const string STATE_SESSION_KEY = 'social_oauth_state';

    public function __construct(
        private readonly SocialAccountService $accounts,
        private readonly IntegrationRegistry $integrations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return SocialAccount::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('social_account.singular')
            ->setEntityLabelInPlural('social_account.plural');
    }

    public function configureActions(Actions $actions): Actions
    {
        // Accounts are created only via OAuth; tokens are not edited manually.
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('platform', 'social_account.platform')->formatValue(fn (mixed $value): string => $this->integrations->label((string) $value));
        yield TextField::new('username', 'social_account.username');
        yield DateTimeField::new('accessTokenExpiresAt', 'social_account.token_expires_at');
        yield DateTimeField::new('connectedAt', 'social_account.connected_at');
    }

    #[AdminRoute('/overview', name: 'overview', options: ['methods' => ['GET']])]
    public function overview(): Response
    {
        $platforms = [];
        foreach ($this->integrations->all() as $key => $integration) {
            $platforms[] = [
                'integration' => $integration,
                'configured' => $integration->oauth()->isConfigured(),
                'configuration_hint' => $integration->oauth()->configurationHint(),
                'account' => $this->accounts->account($key),
                'redirect_uri' => $this->redirectUri($integration),
            ];
        }

        return $this->render('admin/social/accounts.html.twig', ['platforms' => $platforms]);
    }

    #[AdminRoute('/{platform}/connect', name: 'connect', options: ['methods' => ['POST'], 'requirements' => ['platform' => '[a-z][a-z0-9_]*']])]
    public function connect(string $platform, Request $request): Response
    {
        $integration = $this->integration($platform);
        if (!$this->isCsrfTokenValid('social-connect', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if (!$integration->oauth()->isConfigured()) {
            $this->flash('danger', 'social_account.flash.not_configured', ['platform' => $integration->label(), 'variables' => $integration->oauth()->configurationHint()]);

            return $this->redirectToRoute('admin_social_account_overview');
        }

        // state binds the callback to this administrator session (CSRF protection in OAuth).
        $state = bin2hex(random_bytes(16));
        $request->getSession()->set(self::STATE_SESSION_KEY, ['platform' => $integration->key(), 'state' => $state]);

        return $this->redirect($integration->oauth()->authorizationUrl($state, $this->redirectUri($integration)));
    }

    #[AdminRoute('/{platform}/callback', name: 'callback', options: ['methods' => ['GET'], 'requirements' => ['platform' => '[a-z][a-z0-9_]*']])]
    public function callback(string $platform, Request $request): Response
    {
        $integration = $this->integration($platform);
        $session = $request->getSession();
        $expected = $session->get(self::STATE_SESSION_KEY);
        $session->remove(self::STATE_SESSION_KEY);

        $state = $request->query->getString('state');
        if (!\is_array($expected) || ($expected['platform'] ?? null) !== $integration->key() || !\is_string($expected['state'] ?? null) || '' === $state || !hash_equals($expected['state'], $state)) {
            $this->flash('danger', 'social_account.flash.state_mismatch');

            return $this->redirectToRoute('admin_social_account_overview');
        }

        $code = $request->query->getString('code');
        if ('' === $code) {
            // The user declined to grant access (error=access_denied etc.).
            $reason = mb_substr($request->query->getString('error_description', $request->query->getString('error')), 0, 200);
            $this->flash('warning', 'social_account.flash.access_denied', [
                'platform' => $integration->label(),
                'reason' => '' !== $reason ? $reason : new TranslatableMessage('social_account.no_authorization_code', [], 'admin'),
            ]);

            return $this->redirectToRoute('admin_social_account_overview');
        }

        try {
            $account = $this->accounts->connect($integration->key(), $code, $this->redirectUri($integration));
            $this->flash('success', 'social_account.flash.connected', ['platform' => $integration->label(), 'username' => $account->getUsername()]);
        } catch (SocialApiException $e) {
            $this->logger->warning('Social account connection failed', ['platform' => $integration->key(), 'error' => $e->getMessage()]);
            $this->flash('danger', $e);
        }

        return $this->redirectToRoute('admin_social_account_overview');
    }

    #[AdminRoute('/{platform}/disconnect', name: 'disconnect', options: ['methods' => ['POST'], 'requirements' => ['platform' => '[a-z][a-z0-9_]*']])]
    public function disconnect(string $platform, Request $request): Response
    {
        $integration = $this->integration($platform);
        if (!$this->isCsrfTokenValid('social-disconnect', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->accounts->disconnect($integration->key());
        $this->flash('success', 'social_account.flash.disconnected', ['platform' => $integration->label()]);

        return $this->redirectToRoute('admin_social_account_overview');
    }

    private function integration(string $key): SocialIntegrationInterface
    {
        return $this->integrations->has($key) ? $this->integrations->get($key) : throw $this->createNotFoundException();
    }

    private function redirectUri(SocialIntegrationInterface $integration): string
    {
        return $this->generateUrl('admin_social_account_callback', ['platform' => $integration->key()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
