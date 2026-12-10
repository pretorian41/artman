<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test;

use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\SocialPublishingBundle;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A minimal application for kernel tests of integration bundles: the publishing core + the bundle under test.
 *
 * No database needed: in-memory repositories (Test\InMemory), Doctrine only builds metadata.
 * The integrations' HTTP client is MockHttpClient (the test.http_client service).
 *
 *     $kernel = new IntegrationTestKernel([new InstagramBundle()], ['instagram' => ['app_id' => 'x', …]]);
 *     $kernel->boot();
 */
final class IntegrationTestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param list<BundleInterface>               $integrationBundles integration bundles
     * @param array<string, array<string, mixed>> $extensions         extension configuration (key — alias)
     * @param ?class-string                       $subjectClass       the subject entity (the test one by default)
     */
    public function __construct(
        private readonly array $integrationBundles = [],
        private readonly array $extensions = [],
        private readonly ?string $subjectClass = null,
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new SocialPublishingBundle();
        yield from $this->integrationBundles;
    }

    /** Temp directory: in debug, Symfony generates config/reference.php in the project directory, not the package. */
    public function getProjectDir(): string
    {
        // Different vendor/ directories (the application, the standalone package) — different containers.
        $vendor = (string) new \ReflectionClass(Kernel::class)->getFileName();

        return sys_get_temp_dir().'/artman-social-tests/'.md5(serialize([$vendor, array_map(static fn (BundleInterface $b): string => $b::class, $this->integrationBundles), $this->extensions, $this->subjectClass]));
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/cache';
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/log';
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'messenger' => ['transports' => ['sync' => 'sync://']],
            'form' => true,
            'translator' => ['default_path' => '%kernel.project_dir%/translations'],
        ]);
        $container->loadFromExtension('doctrine', [
            'dbal' => ['url' => 'pgsql://test:test@127.0.0.1:5432/test', 'server_version' => '17'],
            'orm' => [
                'mappings' => [
                    'TestSubject' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => __DIR__.'/Subject', 'prefix' => __NAMESPACE__.'\Subject'],
                ],
            ],
        ]);
        $container->loadFromExtension('social_publishing', [
            'subject_class' => $this->subjectClass ?? Subject\TestSubject::class,
            'token_key' => base64_encode(str_repeat('k', 32)),
            'transport_pattern' => 'social_%s',
            'http_client' => 'test.http_client',
        ]);
        foreach ($this->extensions as $alias => $config) {
            $container->loadFromExtension($alias, $config);
        }

        $container->register('test.http_client', MockHttpClient::class)->setPublic(true);
        $container->setAlias('test.form.factory', 'form.factory')->setPublic(true);
        $container->register(Subject\TestSubjectProvider::class)->setPublic(true);
        $container->setAlias(SubjectProviderInterface::class, Subject\TestSubjectProvider::class);

        // No database: in-memory repositories (public, so a test can populate them).
        foreach ([
            PublicationRepositoryInterface::class => InMemory\InMemoryPublicationRepository::class,
            SocialChannelRepositoryInterface::class => InMemory\InMemoryChannelRepository::class,
            SocialAccountRepositoryInterface::class => InMemory\InMemoryAccountRepository::class,
        ] as $interface => $class) {
            $container->register($class)->setPublic(true);
            $container->setAlias($interface, $class)->setPublic(true);
        }
    }
}
