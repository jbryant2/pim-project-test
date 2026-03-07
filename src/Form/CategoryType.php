<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Category;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Category|null $currentCategory */
        $currentCategory = $options['data'] ?? null;
        $currentId = $currentCategory?->getId();

        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'attr' => ['placeholder' => 'e.g. Electronics'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'Optional description'],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Sort Position',
                'required' => false,
                'attr' => ['min' => 0],
            ])
            ->add('parent', EntityType::class, [
                'class' => Category::class,
                'label' => 'Parent Category',
                'required' => false,
                'placeholder' => '— root category —',
                'choice_label' => 'name',
                // Exclude the current category from being its own parent
                'query_builder' => function (\Doctrine\ORM\EntityRepository $er) use ($currentId) {
                    $qb = $er->createQueryBuilder('c')
                        ->orderBy('c.name', 'ASC');

                    if ($currentId !== null) {
                        $qb->andWhere('c.id != :id')->setParameter('id', $currentId);
                    }

                    return $qb;
                },
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Category::class,
        ]);
    }
}
