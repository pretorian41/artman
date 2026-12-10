<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test\Subject;

use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'test_subject')]
class TestSubject implements PublishableSubjectInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\Column]
        public string $title = 'Sunset',
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
