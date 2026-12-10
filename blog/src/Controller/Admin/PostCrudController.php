<?php

namespace App\Controller\Admin;

use App\Entity\Post;
use App\Partner\PartnerAdminApi;
use App\Partner\PartnerApiException;
use App\Partner\StrapiMedia;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

class PostCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly PartnerAdminApi $api,
        private readonly StrapiMedia $media,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Post::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Article')
            ->setEntityLabelInPlural('Articles')
            ->setPageTitle('index', 'Gestion des Articles');
    }

    public function configureFields(string $pageName): iterable
    {
        $post = $this->getContext()?->getEntity()->getInstance();
        $actuelle = $post instanceof Post ? $post->getImage() : null;

        return [
            IdField::new('id')->hideOnForm(),
            TextField::new('title', 'Titre'),
            TextField::new('excerpt', 'Résumé'),
            TextEditorField::new('content', 'Contenu')->hideOnIndex(),
            // Envoyée à Strapi (bucket Supabase en production) : l'article garde son adresse.
            Field::new('imageFile', 'Image')
                ->onlyOnForms()
                // Zone de dépôt (glisser-déposer ou clic), voir public/js/admin-image.js.
                ->addCssClass('bz-depot-image')
                ->setFormType(FileType::class)
                ->setFormTypeOptions([
                    'mapped' => false,
                    'required' => Crud::PAGE_NEW === $pageName,
                    'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                    'constraints' => [
                        ...(Crud::PAGE_NEW === $pageName ? [new Assert\NotNull(message: 'Choisissez une image.')] : []),
                        new Assert\Image(
                            maxSize: '5Mi',
                            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                            maxSizeMessage: 'L’image ne doit pas dépasser 5 Mo.',
                            mimeTypesMessage: 'Formats acceptés : JPEG, PNG ou WebP.',
                        ),
                    ],
                ])
                ->setHelp('Glissez une image dans la zone ou cliquez pour en choisir une. JPEG, PNG ou WebP, 5 Mo maximum.'.($actuelle
                    ? \sprintf('<br>Image actuelle (gardée si aucun fichier n’est choisi) :<br><img src="%s" alt="" style="max-width:240px;margin-top:6px;border-radius:8px">', htmlspecialchars($actuelle, \ENT_QUOTES))
                    : '')),
            // En liste : adresse complète (Strapi / Supabase) ou ancien chemin local.
            ImageField::new('image', 'Image')->hideOnForm()->setSortable(false),
            // Liste déroulante classique : le widget de recherche se refermait tout
            // seul sur téléphone (le clavier qui s'ouvre fait perdre le focus).
            AssociationField::new('category', 'Catégorie')->renderAsNativeWidget(),
            IntegerField::new('readTime', 'Temps de lecture (min)'),
            BooleanField::new('isFeatured', 'À la une'),
        ];
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            ->addCssFile('css/admin-image.css')
            ->addJsFile('js/admin-image.js');
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withImageUpload(parent::createNewFormBuilder($entityDto, $formOptions, $context));
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->withImageUpload(parent::createEditFormBuilder($entityDto, $formOptions, $context));
    }

    /**
     * Une fois le formulaire validé, envoie l'image à Strapi et enregistre son
     * adresse. Si l'API refuse, l'erreur s'affiche sous le champ.
     */
    private function withImageUpload(FormBuilderInterface $builder): FormBuilderInterface
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $post = $form->getData();
            $file = $form->has('imageFile') ? $form->get('imageFile')->getData() : null;
            if (!$post instanceof Post || !$file instanceof UploadedFile || !$form->isValid()) {
                return;
            }

            try {
                $url = $this->api->uploadMedia($file->getPathname(), $file->getClientOriginalName(), (string) $post->getTitle());
                $post->setImage($this->media->url($url) ?? $url);
            } catch (PartnerApiException $exception) {
                $form->get('imageFile')->addError(new FormError($exception->getMessage()));
            }
        }, -10);

        return $builder;
    }
}
