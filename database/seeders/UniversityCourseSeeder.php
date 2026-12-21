<?php

namespace Database\Seeders;

use App\Models\Level;
use App\Models\PartnerUniversity;
use App\Models\UniversityCourse;
use Illuminate\Database\Seeder;

class UniversityCourseSeeder extends Seeder
{
    public function run(): void
    {
        if (PartnerUniversity::count() === 0) {
            (new PartnerUniversitySeeder())->run();
        }

        $unis = PartnerUniversity::all()->keyBy('sigle');
        $levels = Level::all()->keyBy('code');

        $courses = [
            [
                'sigle'          => 'UnB',
                'level_code'     => 'A1',
                'title'          => 'Portugais Intensif A1 — Campus de Brasília',
                'description'    => 'Programme complet d’initiation au portugais brésilien sur le campus de l’Universidade de Brasília avec encadrement consulaire VITEM IV.',
                'region'         => 'Brasília — Distrito Federal',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 480.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 180.00,
                'installment_2_amount' => 150.00,
                'installment_3_amount' => 150.00,
                'position'       => 1,
            ],
            [
                'sigle'          => 'UnB',
                'level_code'     => 'CELPE',
                'title'          => 'Préparation Intensive CELPE-Bras — Brasília',
                'description'    => 'Préparation ciblée à l’examen officiel CELPE-Bras avec simulations d’épreuves orales et écrites à Brasília.',
                'region'         => 'Brasília — Distrito Federal',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 580.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 200.00,
                'installment_2_amount' => 190.00,
                'installment_3_amount' => 190.00,
                'position'       => 2,
            ],
            [
                'sigle'          => 'USP',
                'level_code'     => 'A1',
                'title'          => 'Portugais Académique & Immersion — São Paulo',
                'description'    => 'Formation de langue portugaise au cœur de São Paulo, idéale pour intégrer les facultés de l’Universidade de São Paulo.',
                'region'         => 'São Paulo — São Paulo',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 540.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 200.00,
                'installment_2_amount' => 170.00,
                'installment_3_amount' => 170.00,
                'position'       => 3,
            ],
            [
                'sigle'          => 'UNICAMP',
                'level_code'     => 'A2',
                'title'          => 'Portugais Scientifique & Technologique — Campinas',
                'description'    => 'Cursus conçu pour les étudiants en sciences, ingénierie et recherche visant le pôle d’innovation de Campinas.',
                'region'         => 'Campinas — São Paulo',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 510.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 190.00,
                'installment_2_amount' => 160.00,
                'installment_3_amount' => 160.00,
                'position'       => 4,
            ],
            [
                'sigle'          => 'UFRJ',
                'level_code'     => 'B1',
                'title'          => 'Immersion Culturelle & Portugais — Rio de Janeiro',
                'description'    => 'Perfectionnement linguistique et culturel sur campus à Rio de Janeiro avec ateliers pratiques.',
                'region'         => 'Rio de Janeiro — Rio de Janeiro',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 520.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 180.00,
                'installment_2_amount' => 170.00,
                'installment_3_amount' => 170.00,
                'position'       => 5,
            ],
            [
                'sigle'          => 'UFMG',
                'level_code'     => 'A1',
                'title'          => 'Portugais Universitaire — Belo Horizonte',
                'description'    => 'Programme structuré à Belo Horizonte (Minas Gerais) combinant grammaire, expression orale et accompagnement administratif.',
                'region'         => 'Belo Horizonte — Minas Gerais',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 460.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 160.00,
                'installment_2_amount' => 150.00,
                'installment_3_amount' => 150.00,
                'position'       => 6,
            ],
            [
                'sigle'          => 'UFRGS',
                'level_code'     => 'B2',
                'title'          => 'Portugais Avancé & Passerelle Universitaire — Porto Alegre',
                'description'    => 'Maîtrise avancée du portugais académique à Porto Alegre (Rio Grande do Sul) pour l’entrée directe en licence ou master.',
                'region'         => 'Porto Alegre — Rio Grande do Sul',
                'study_mode'     => 'in_person_brazil',
                'duration_label' => '3 mois · 20h / semaine',
                'price'          => 490.00,
                'currency'       => 'EUR',
                'installment_1_amount' => 170.00,
                'installment_2_amount' => 160.00,
                'installment_3_amount' => 160.00,
                'position'       => 7,
            ],
        ];

        foreach ($courses as $item) {
            $uni = $unis->get($item['sigle']);
            $lvl = $levels->get($item['level_code']);

            UniversityCourse::firstOrCreate(
                ['title' => $item['title']],
                [
                    'partner_university_id' => $uni?->id,
                    'level_id'              => $lvl?->id,
                    'description'           => $item['description'],
                    'region'                => $item['region'],
                    'study_mode'            => $item['study_mode'],
                    'duration_label'        => $item['duration_label'],
                    'price'                 => $item['price'],
                    'currency'              => $item['currency'],
                    'installment_1_amount'  => $item['installment_1_amount'],
                    'installment_2_amount'  => $item['installment_2_amount'],
                    'installment_3_amount'  => $item['installment_3_amount'],
                    'is_active'             => true,
                    'position'              => $item['position'],
                ]
            );
        }
    }
}
