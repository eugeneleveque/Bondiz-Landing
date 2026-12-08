<?php

namespace App\Form;

use App\Partner\OpeningHours;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fiche modifiable par le partenaire. Les données sont un simple tableau,
 * envoyé à Strapi (voir toApiData / fromApiData). Le nom, la catégorie et
 * l'e-mail restent gérés par l'équipe.
 */
class EstablishmentType extends AbstractType
{
    public const JOURS = [
        'monday' => 'Lundi',
        'tuesday' => 'Mardi',
        'wednesday' => 'Mercredi',
        'thursday' => 'Jeudi',
        'friday' => 'Vendredi',
        'saturday' => 'Samedi',
        'sunday' => 'Dimanche',
    ];

    private const CHAMPS = ['address', 'postalCode', 'city', 'phone', 'website', 'description'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $texte = static fn (string $label, int $max, array $attr = [], array $constraints = []) => [
            'label' => $label,
            'required' => false,
            'attr' => $attr + ['maxlength' => $max],
            'constraints' => [new Assert\Length(max: $max), ...$constraints],
        ];

        $builder
            ->add('address', TextType::class, $texte('Adresse', 255, ['placeholder' => '12 rue Saint-Laud']))
            ->add('postalCode', TextType::class, $texte('Code postal', 5, ['inputmode' => 'numeric'], [
                new Assert\Regex('/^\d{5}$/', message: 'Le code postal comporte 5 chiffres.'),
            ]))
            ->add('city', TextType::class, $texte('Ville', 255))
            ->add('phone', TelType::class, $texte('Téléphone', 30, ['placeholder' => '02 41 00 00 00']))
            ->add('website', UrlType::class, $texte('Site web', 255, ['placeholder' => 'https://…'], [
                new Assert\Url(protocols: ['http', 'https'], message: 'Indiquez une adresse web valide.', requireTld: true),
            ]) + ['default_protocol' => null])
            ->add('description', TextareaType::class, $texte('Description', 3000, [
                'rows' => 7,
                'placeholder' => 'Ce qu’on fait chez vous, l’ambiance, ce qui vous rend unique…',
            ]));

        // Horaires : pour chaque jour, « Fermé » ou jusqu'à deux créneaux début / fin.
        $heure = static fn (string $label) => [
            'label' => $label,
            'required' => false,
            'widget' => 'single_text',
            'input' => 'string',
            'input_format' => 'H:i',
            'with_seconds' => false,
        ];
        foreach (array_keys(self::JOURS) as $jour) {
            $builder->add($jour.'_ferme', CheckboxType::class, ['label' => 'Fermé', 'required' => false]);
            for ($i = 1; $i <= OpeningHours::MAX_SLOTS; ++$i) {
                $builder
                    ->add($jour.'_debut'.$i, TimeType::class, $heure('Ouverture'))
                    ->add($jour.'_fin'.$i, TimeType::class, $heure('Fermeture'));
            }
            // Ancienne saisie libre qu'on ne sait pas relire : gardée tant que le jour n'est pas ressaisi.
            $builder->add($jour.'_ancien', HiddenType::class, ['required' => false]);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            $data = $form->getData();
            foreach (array_keys(self::JOURS) as $jour) {
                if (!empty($data[$jour.'_ferme'])) {
                    continue;
                }
                for ($i = 1; $i <= OpeningHours::MAX_SLOTS; ++$i) {
                    $debut = $data[$jour.'_debut'.$i] ?? null;
                    $fin = $data[$jour.'_fin'.$i] ?? null;
                    if (($debut xor $fin) || ($debut && $debut === $fin)) {
                        $form->get($jour.'_fin'.$i)->addError(new FormError(
                            $debut === $fin ? 'L’heure de fermeture doit différer de l’ouverture.' : 'Indiquez l’heure d’ouverture et celle de fermeture.'
                        ));
                    }
                }
            }
        });
    }

    /**
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    public static function fromApiData(array $profile): array
    {
        $data = [];
        foreach (self::CHAMPS as $champ) {
            $data[$champ] = $profile[$champ] ?? null;
        }
        foreach (array_keys(self::JOURS) as $jour) {
            $texte = $profile['openingHours'][$jour] ?? null;
            $horaires = OpeningHours::parse($texte);
            $data[$jour.'_ferme'] = $horaires['closed'] ?? false;
            $data[$jour.'_ancien'] = null === $horaires ? $texte : null;
            for ($i = 1; $i <= OpeningHours::MAX_SLOTS; ++$i) {
                $data[$jour.'_debut'.$i] = $horaires['slots'][$i - 1][0] ?? null;
                $data[$jour.'_fin'.$i] = $horaires['slots'][$i - 1][1] ?? null;
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function toApiData(array $data): array
    {
        $profile = [];
        foreach (self::CHAMPS as $champ) {
            $profile[$champ] = $data[$champ] ?? null;
        }
        foreach (array_keys(self::JOURS) as $jour) {
            $creneaux = [];
            for ($i = 1; $i <= OpeningHours::MAX_SLOTS; ++$i) {
                $creneaux[] = [$data[$jour.'_debut'.$i] ?? null, $data[$jour.'_fin'.$i] ?? null];
            }
            $profile['openingHours'][$jour] = OpeningHours::format(!empty($data[$jour.'_ferme']), $creneaux)
                ?? (($data[$jour.'_ancien'] ?? '') ?: null);
        }

        return $profile;
    }
}
