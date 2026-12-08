<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        $events = [
            [
                'title'               => 'Webinaire d’Orientation : Étudier au Brésil en 2027',
                'description'         => 'Session en direct avec nos conseillers pour tout comprendre sur les universités fédérales (UnB, USP, UFRJ), le visa VITEM IV et la vie étudiante au Brésil.',
                'event_type'          => 'online',
                'starts_at'           => now()->addDays(14)->setTime(17, 0),
                'location'            => 'En ligne (Zoom / Google Meet)',
                'meeting_url'         => 'https://meet.google.com/bresil-orientation',
                'requires_invitation' => false,
                'invitation_price'    => null,
                'currency'            => 'EUR',
                'allow_exchange'      => false,
                'is_published'        => true,
            ],
            [
                'title'               => 'Forum International des Étudiants & Mobilité Brésil',
                'description'         => 'Rencontre officielle en présentiel avec lettre d’invitation nominative. Échangez directement avec l’équipe sur les modalités de votre invitation avant règlement.',
                'event_type'          => 'in_person',
                'starts_at'           => now()->addDays(35)->setTime(10, 0),
                'location'            => 'Brasília — Centre de Conférences Universitaire',
                'meeting_url'         => null,
                'requires_invitation' => true,
                'invitation_price'    => 120.00,
                'currency'            => 'EUR',
                'allow_exchange'      => true,
                'is_published'        => true,
            ],
            [
                'title'               => 'Journée Immersive CELPE-Bras & Réseautage',
                'description'         => 'Atelier pratique en présentiel avec fiche d’invitation officielle délivrée dès réception du règlement direct.',
                'event_type'          => 'in_person',
                'starts_at'           => now()->addDays(45)->setTime(9, 30),
                'location'            => 'São Paulo — Campus USP',
                'meeting_url'         => null,
                'requires_invitation' => true,
                'invitation_price'    => 75.00,
                'currency'            => 'EUR',
                'allow_exchange'      => false,
                'is_published'        => true,
            ],
        ];

        foreach ($events as $item) {
            Event::firstOrCreate(['title' => $item['title']], $item);
        }
    }
}
