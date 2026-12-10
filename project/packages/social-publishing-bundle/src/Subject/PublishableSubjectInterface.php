<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Subject;

use Symfony\Component\Uid\Uuid;

/**
 * An application entity that gets published to social networks (a portfolio work, etc.).
 *
 * The bundle does not know the class: Doctrine substitutes it via resolve_target_entities
 * (the social_publishing.subject_class option). The bundle gets all content through
 * SubjectProviderInterface, so only an identifier is required from the entity.
 */
interface PublishableSubjectInterface extends \Stringable
{
    public function getId(): Uuid;
}
