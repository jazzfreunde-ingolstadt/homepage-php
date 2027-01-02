<?php

declare(strict_types=1);

namespace Jazzfreunde\Api\Form;

use InvalidArgumentException;
use Jazzfreunde\Api\Validation\Attribute\EmailDomainDns;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

use function is_string;

/**
 * Formular für Newsletter Abonnement.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NewsletterSubscriptionType extends AbstractType
{
    /**
     * {@inheritDoc}
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $action = $options['action'] ?? '';
        if (!is_string($action)) {
            throw new InvalidArgumentException('The form action must be a string.');
        }

        $builder
            ->setAction($action)
            ->add('email', EmailType::class, [
                'label' => 'Geben Sie Ihre Email-Adresse an',
                'required' => true,
                'constraints' => [
                    new Assert\Email(message: 'The email {{ value }} is not a valid email.'),
                    new EmailDomainDns(),
                ],
            ])
            ->add('website', TextType::class, [
                'label' => false,
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'autocomplete' => 'off',
                    'aria-hidden' => 'true',
                    'tabindex' => '-1',
                ],
            ])
            ->add('subscribe', SubmitType::class, ['label' => 'Benachrichtige mich'])
            ->getForm();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // the name of the hidden HTML field that stores the token
            'csrf_field_name' => '_csrf_token',
        ]);
    }
}
