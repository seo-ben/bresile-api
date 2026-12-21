<?php

namespace App\Filament\Resources\UserNotifications\Pages;

use App\Filament\Resources\UserNotifications\UserNotificationResource;
use App\Models\User;
use App\Services\StudentNotificationService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUserNotifications extends ListRecords
{
    protected static string $resource = UserNotificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Envoyer une Notification'))
                ->icon('heroicon-m-paper-airplane')
                ->modalHeading(__('Nouvelle Notification Étudiant (App + E-mail)'))
                ->modalWidth('2xl')
                ->using(function (array $data) {
                    $user = User::with('profile')->findOrFail($data['user_id']);
                    return StudentNotificationService::notify(
                        user: $user,
                        type: 'admin_message',
                        title: (string) $data['title'],
                        body: (string) $data['body'],
                        actionTab: $data['action_tab'] ?? 'overview',
                        tone: $data['tone'] ?? 'info',
                        sendEmail: (bool) ($data['send_email_now'] ?? true)
                    );
                }),
        ];
    }
}
