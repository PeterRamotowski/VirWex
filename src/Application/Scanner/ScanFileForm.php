<?php

namespace App\Application\Scanner;

use App\Domain\Scan\ScanFileRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Form type for file scanning requests.
 */
class ScanFileForm extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'form.file_label',
                'required' => true,
                'attr' => [
                    'accept' => implode(',', [
                        '.php',
                        '.txt',
                        '.zip',
                        '.tar',
                        '.gz',
                        '.tgz',
                        '.pdf',
                        '.doc',
                        '.docx',
                        '.docm',
                        '.xls',
                        '.xlsx',
                        '.xlsm',
                        '.ppt',
                        '.pptm',
                        '.rtf',
                    ]),
                ],
            ])
            ->add('scanners', ChoiceType::class, [
                'label' => 'form.scanners_label',
                'choices' => $options['available_scanners'],
                'multiple' => true,
                'expanded' => true,
                'required' => true,
                'choice_translation_domain' => false,
                'attr' => [
                    'class' => 'scanner-checkboxes',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ScanFileRequest::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'file_scan',
            'available_scanners' => [],
        ]);

        $resolver->setRequired('available_scanners');
        $resolver->setAllowedTypes('available_scanners', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'file_scan';
    }
}
