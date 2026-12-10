<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test\Subject;

use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;

final class TestSubjectProvider implements SubjectProviderInterface
{
    public bool $publishable = true;
    public string $description = 'Oil on canvas';

    /** @var list<SubjectImage> */
    public array $images;

    public function __construct()
    {
        $this->images = [
            new SubjectImage('img-1', 'one.jpg', 1080, 1350, 'https://cdn.test/one.jpg', 'https://cdn.test/t/one.jpg', 'Alt one'),
            new SubjectImage('img-2', 'two.jpg', 1080, 1080, 'https://cdn.test/two.jpg'),
        ];
    }

    public function isPublishable(PublishableSubjectInterface $subject): bool
    {
        return $this->publishable;
    }

    public function content(PublishableSubjectInterface $subject): SubjectContent
    {
        return new SubjectContent((string) $subject, $this->description, ['oil'], 'https://site.test/works/'.$subject->getId(), $this->images);
    }
}
