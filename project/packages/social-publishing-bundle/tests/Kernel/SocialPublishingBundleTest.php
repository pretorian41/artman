<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Kernel;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Entity\SocialChannel;
use Artman\SocialPublishing\Form\SocialChannelsType;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\Test\IntegrationTestKernel;
use Artman\SocialPublishing\Test\Subject\TestSubject;
use Artman\SocialPublishing\Tests\Fixtures\FakeUpdatableIntegration;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * The bundle in a real container: services, Doctrine mapping with the substituted entity, a form with an integration.
 */
final class SocialPublishingBundleTest extends TestCase
{
    public function testIntegrationServiceIsDiscoveredByTag(): void
    {
        $container = $this->boot()->getContainer()->get('test.service_container');

        $registry = $container->get(IntegrationRegistry::class);
        self::assertInstanceOf(IntegrationRegistry::class, $registry);
        self::assertSame(['fake'], array_keys($registry->all()));
        self::assertTrue($container->has(PublicationRepositoryInterface::class));
        self::assertTrue($container->has(SocialChannelRepositoryInterface::class));
        self::assertTrue($container->has(SocialAccountRepositoryInterface::class));
    }

    public function testSubjectInterfaceIsResolvedToApplicationEntity(): void
    {
        $em = $this->boot()->getContainer()->get('test.service_container')->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        foreach ([Publication::class, SocialChannel::class] as $class) {
            $mapping = $em->getClassMetadata($class)->getAssociationMapping('subject');
            self::assertSame(TestSubject::class, $mapping->targetEntity, $class);
        }
        self::assertSame('publication', $em->getClassMetadata(Publication::class)->getTableName());
    }

    public function testChannelsFormHasCheckboxPerIntegration(): void
    {
        $forms = $this->boot()->getContainer()->get('test.form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        $form = $forms->create(SocialChannelsType::class, null, ['subject' => new TestSubject()]);

        self::assertTrue($form->has('fake'));
        self::assertTrue($form->get('fake')->has('enabled'));
        self::assertTrue($form->get('fake')->get('options')->has('caption'));
        self::assertTrue($form->has('scheduledAt'));
    }

    private function boot(): IntegrationTestKernel
    {
        $kernel = new IntegrationTestKernel([new FakeIntegrationBundle()]);
        $kernel->boot();

        return $kernel;
    }
}

/**
 * An integration bundle in miniature: registers a service, the core finds it by interface.
 */
final class FakeIntegrationBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->register(FakeUpdatableIntegration::class)->setAutoconfigured(true);
    }
}
