<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Category;
use App\Entity\Product;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Product Name',
                'attr' => ['placeholder' => 'e.g. Wireless Headphones Pro'],
            ])
            ->add('sku', TextType::class, [
                'label' => 'SKU',
                'attr' => ['placeholder' => 'e.g. WHP-001'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 5],
            ])
            ->add('price', MoneyType::class, [
                'label' => 'Price',
                'required' => false,
                'currency' => 'USD',
                'scale' => 2,
                'constraints' => [
                    new Assert\PositiveOrZero(),
                ],
            ])
            ->add('stock', IntegerType::class, [
                'label' => 'Stock',
                'attr' => ['min' => 0],
                'constraints' => [
                    new Assert\PositiveOrZero(),
                ],
            ])
            ->add('status', ChoiceType::class, [
                'label' => 'Status',
                'choices' => [
                    'Draft' => Product::STATUS_DRAFT,
                    'Active' => Product::STATUS_ACTIVE,
                    'Inactive' => Product::STATUS_INACTIVE,
                ],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'label' => 'Category',
                'required' => false,
                'placeholder' => '— no category —',
                'choice_label' => function (Category $cat) {
                    // Indent children visually in the select
                    $prefix = $cat->getParent() !== null ? '  └ ' : '';

                    return $prefix.$cat->getName();
                },
                'query_builder' => fn(\Doctrine\ORM\EntityRepository $er) => $er
                    ->createQueryBuilder('c')
                    ->leftJoin('c.parent', 'p')
                    ->addSelect('p')
                    ->orderBy('COALESCE(p.name, c.name)', 'ASC')
                    ->addOrderBy('c.name', 'ASC'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Product::class,
        ]);
    }
}
