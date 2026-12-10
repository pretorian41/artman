<?php

declare(strict_types=1);

namespace App\Tests\Integration\Application;

use App\Application\Catalog\ProjectService;
use App\Application\Media\InvalidImageException;
use App\Application\Media\Message\GenerateImageVariants;
use App\Application\Media\Message\GenerateImageVariantsHandler;
use App\Application\Media\Message\ProcessProjectImage;
use App\Application\Media\Message\ProcessProjectImageHandler;
use App\Application\Media\ProjectImageService;
use App\Application\Media\ProjectImageUploader;
use App\Domain\Catalog\Entity\Project;
use App\Domain\Catalog\Entity\ProjectImage;
use App\Domain\Catalog\Repository\ProjectImageRepositoryInterface;
use App\Domain\Catalog\Repository\ProjectRepositoryInterface;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\MediaStorageTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Upload → queue → processing → deletion on real storage (media_test) and Imagick.
 */
final class ProjectImagePipelineTest extends IntegrationTestCase
{
    use MediaStorageTrait;

    protected function tearDown(): void
    {
        $this->purgeTestMedia();
        parent::tearDown();
    }

    public function testUploadStoresOriginalAndQueuesProcessing(): void
    {
        $project = $this->loadDraftProject();

        $image = self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->jpeg(), '../../evil/Фото.jpg');

        self::assertSame('Фото.jpg', $image->getOriginalFilename(), 'path is stripped from client filename');
        self::assertMatchesRegularExpression('#^originals/[0-9a-f]{2}/[0-9a-f]{32}\.jpg$#', $image->getStoragePath());
        self::assertFileExists(self::mediaStorageDir().'/'.$image->getStoragePath());
        self::assertFalse($image->isProcessed());

        $sent = $this->asyncTransport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(ProcessProjectImage::class, $message);
        self::assertSame($image->getId()->toRfc4122(), $message->imageId);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'php disguised as jpg' => ['jpg', '<?php system($_GET["c"]);'];
        yield 'svg' => ['svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'];
        yield 'empty' => ['jpg', ''];
        yield 'truncated jpeg' => ['jpg', "\xFF\xD8\xFF\xE0garbage"];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFilesAreRejectedAndNothingIsStored(string $extension, string $contents): void
    {
        $project = $this->loadDraftProject();

        try {
            self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->file($extension, $contents), 'x.'.$extension);
            self::fail('Expected InvalidImageException');
        } catch (InvalidImageException) {
        }

        self::assertSame([], glob(self::mediaStorageDir().'/originals/*/*') ?: []);
        self::assertSame([], $this->asyncTransport()->getSent());
    }

    public function testHandlerGeneratesDerivedImagesHonouringExifOrientation(): void
    {
        $project = $this->loadDraftProject();
        // Phone photo: stored as 400×200 with EXIF Orientation=6 (rotate 90° clockwise).
        $image = self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->jpeg(400, 200, 6), 'phone.jpg');

        $this->process($image);

        $processed = $this->reloadImage($image);
        self::assertTrue($processed->isProcessed());
        self::assertSame([200, 400], [$processed->getWidth(), $processed->getHeight()]);

        $optimized = new \Imagick(self::mediaStorageDir().'/'.$processed->getOptimizedPath());
        self::assertSame('JPEG', $optimized->getImageFormat());
        self::assertSame([200, 400], [$optimized->getImageWidth(), $optimized->getImageHeight()]);
        self::assertSame([], $optimized->getImageProperties('exif:*'), 'metadata is stripped');
        // The original's blue left strip must be on top after rotation.
        self::assertGreaterThan(200, $optimized->getImagePixelColor(100, 10)->getColor()['b']);

        $thumbnail = new \Imagick(self::mediaStorageDir().'/'.$processed->getThumbnailPath());
        self::assertSame('WEBP', $thumbnail->getImageFormat());
    }

    public function testLargeImagesAreDownscaledAndTransparencyBecomesWhite(): void
    {
        $project = $this->loadDraftProject();
        $uploader = self::getService(ProjectImageUploader::class);
        $large = $uploader->upload($project, $this->testImages()->webp(3000, 1500), 'large.webp');
        $transparent = $uploader->upload($project, $this->testImages()->png(), 'alpha.png');

        $this->process($large);
        $this->process($transparent);

        $large = $this->reloadImage($large);
        $optimized = new \Imagick(self::mediaStorageDir().'/'.$large->getOptimizedPath());
        $thumbnail = new \Imagick(self::mediaStorageDir().'/'.$large->getThumbnailPath());
        self::assertSame([2048, 1024], [$optimized->getImageWidth(), $optimized->getImageHeight()]);
        self::assertSame([800, 400], [$thumbnail->getImageWidth(), $thumbnail->getImageHeight()]);

        // Responsive WebP variants for srcset: 1280 and 2048 px on the long side.
        $variants = $large->getVariants();
        self::assertSame([1280, 2048], array_keys($variants));
        $variant = new \Imagick(self::mediaStorageDir().'/'.$variants[1280]);
        self::assertSame('WEBP', $variant->getImageFormat());
        self::assertSame([1280, 640], [$variant->getImageWidth(), $variant->getImageHeight()]);

        $transparent = $this->reloadImage($transparent);
        $jpeg = new \Imagick(self::mediaStorageDir().'/'.$transparent->getOptimizedPath());
        self::assertSame(['r' => 255, 'g' => 255, 'b' => 255, 'a' => 1], $jpeg->getImagePixelColor(10, 10)->getColor());
    }

    public function testHandlerIsIdempotentAndSkipsDeletedImages(): void
    {
        $project = $this->loadDraftProject();
        $image = self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->jpeg(), 'a.jpg');
        $message = new ProcessProjectImage($image->getId()->toRfc4122());
        $handler = self::getService(ProcessProjectImageHandler::class);

        $handler($message);
        $optimizedFile = self::mediaStorageDir().'/'.$this->reloadImage($image)->getOptimizedPath();
        $mtime = filemtime($optimizedFile);
        clearstatcache();

        $handler($message); // redelivery
        self::assertSame($mtime, filemtime($optimizedFile), 'already processed image is not regenerated');

        $handler(new ProcessProjectImage('01890000-0000-7000-8000-000000000000'));
        $handler(new ProcessProjectImage('not-a-uuid'));
        $this->addToAssertionCount(1); // throws no exceptions
    }

    public function testSmallImageGetsOneFullSizeVariantWithoutUpscaling(): void
    {
        $project = $this->loadDraftProject();
        $image = self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->jpeg(400, 200), 'small.jpg');

        $this->process($image);

        $variants = $this->reloadImage($image)->getVariants();
        self::assertSame([1280], array_keys($variants));
        $variant = new \Imagick(self::mediaStorageDir().'/'.$variants[1280]);
        self::assertSame([400, 200], [$variant->getImageWidth(), $variant->getImageHeight()]);
    }

    public function testVariantsAreGeneratedForImagesProcessedBeforeThem(): void
    {
        $project = $this->loadDraftProject();
        $image = self::getService(ProjectImageUploader::class)->upload($project, $this->testImages()->jpeg(), 'old.jpg');
        $this->process($image);
        $image = $this->reloadImage($image);
        $image->setVariants([]); // as processed before variants existed
        self::getService(ProjectImageRepositoryInterface::class)->save($image);

        self::assertContains($image->getId()->toRfc4122(), self::getService(ProjectImageRepositoryInterface::class)->findIdsWithoutVariants());

        $handler = self::getService(GenerateImageVariantsHandler::class);
        $handler(new GenerateImageVariants($image->getId()->toRfc4122()));
        $handler(new GenerateImageVariants('not-a-uuid'));

        $variants = $this->reloadImage($image)->getVariants();
        self::assertCount(1, $variants);
        self::assertFileExists(self::mediaStorageDir().'/'.array_values($variants)[0]);
        self::assertNotContains($image->getId()->toRfc4122(), self::getService(ProjectImageRepositoryInterface::class)->findIdsWithoutVariants());
    }

    public function testDeletingImageAndProjectRemovesFiles(): void
    {
        $project = $this->loadDraftProject();
        $uploader = self::getService(ProjectImageUploader::class);
        $first = $uploader->upload($project, $this->testImages()->jpeg(), 'a.jpg');
        $second = $uploader->upload($project, $this->testImages()->jpeg(), 'b.jpg');
        $this->process($first);
        $this->process($second);

        $first = $this->reloadImage($first);
        $firstFiles = $first->getStoredPaths();
        self::assertCount(4, $firstFiles, 'original, optimized JPEG, thumbnail, one full-size WebP variant');

        self::getService(ProjectImageService::class)->delete($first);
        foreach ($firstFiles as $path) {
            self::assertFileDoesNotExist(self::mediaStorageDir().'/'.$path);
        }

        $project = self::getService(ProjectRepositoryInterface::class)->findById($project->getId());
        self::assertNotNull($project);
        self::assertCount(1, $project->getImages());
        self::assertSame(0, $project->getImages()[0]->getPosition(), 'positions are renumbered');

        self::getService(ProjectService::class)->delete($project);
        self::assertSame([], glob(self::mediaStorageDir().'/*/*/*') ?: []);
    }

    private function loadDraftProject(): Project
    {
        $fixtures = self::loadOrm(['Catalog/catalog.yaml']);
        $fixture = $fixtures['project_draft'];
        \assert($fixture instanceof Project);

        $project = self::getService(ProjectRepositoryInterface::class)->findById($fixture->getId());
        \assert(null !== $project);

        return $project;
    }

    private function process(ProjectImage $image): void
    {
        self::getService(ProcessProjectImageHandler::class)(new ProcessProjectImage($image->getId()->toRfc4122()));
    }

    private function reloadImage(ProjectImage $image): ProjectImage
    {
        self::getEntityManager()->clear();
        $reloaded = self::getService(ProjectImageRepositoryInterface::class)->findById($image->getId());
        \assert(null !== $reloaded);

        return $reloaded;
    }

    private function asyncTransport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
