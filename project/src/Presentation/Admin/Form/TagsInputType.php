<?php

declare(strict_types=1);

namespace App\Presentation\Admin\Form;

use App\Application\Catalog\TagService;
use App\Domain\Catalog\Entity\Tag;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Tags as a comma-separated string: "Acrylic, Ukraine". Unknown tags are created automatically.
 *
 * @extends AbstractType<list<Tag>>
 */
final class TagsInputType extends AbstractType
{
    public function __construct(
        private readonly TagService $tags,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static function (mixed $tags): string {
                $names = [];
                foreach (is_iterable($tags) ? $tags : [] as $tag) {
                    if ($tag instanceof Tag) {
                        $names[] = $tag->getName();
                    }
                }

                return implode(', ', $names);
            },
            fn (?string $value): array => $this->tags->resolve(explode(',', (string) $value)),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'required' => false,
            // Compare by object: the form calls addTag()/removeTag().
            'by_reference' => false,
            'attr' => ['placeholder' => 'project.tags_placeholder'],
            'translation_domain' => 'admin',
        ]);

        // EasyAdmin's AssociationConfigurator always passes EntityType options;
        // this type does not need them, so we accept and ignore them.
        $resolver->setDefined(['class', 'multiple', 'query_builder']);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
