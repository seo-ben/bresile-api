<?php

namespace App\Filament\Concerns;

use App\Support\AdminPermissionRegistry;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces per-user module and write/delete permissions created by Super Admin.
 *
 * @mixin Resource
 */
trait HasAdminPermissions
{
    public static function getPermissionModule(): ?string
    {
        return AdminPermissionRegistry::moduleForClass(static::class);
    }

    public static function canAccess(): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canAccess();
        }

        return AdminPermissionRegistry::canCurrentAccessModule($module);
    }

    public static function canViewAny(): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canViewAny();
        }

        return AdminPermissionRegistry::canCurrentAccessModule($module);
    }

    public static function canView(Model $record): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canView($record);
        }

        return AdminPermissionRegistry::canCurrentAccessModule($module);
    }

    public static function canCreate(): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canCreate();
        }

        return AdminPermissionRegistry::canWriteModule(AdminPermissionRegistry::currentUser(), $module);
    }

    public static function canEdit(Model $record): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canEdit($record);
        }

        return AdminPermissionRegistry::canModifyRecord(AdminPermissionRegistry::currentUser(), $module, $record);
    }

    public static function canDelete(Model $record): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canDelete($record);
        }

        return AdminPermissionRegistry::canModifyRecord(AdminPermissionRegistry::currentUser(), $module, $record);
    }

    public static function canDeleteAny(): bool
    {
        $module = static::getPermissionModule();
        if (! $module) {
            return parent::canDeleteAny();
        }

        return AdminPermissionRegistry::canWriteModule(AdminPermissionRegistry::currentUser(), $module);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }

    public static function getForceDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function getForceDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }

    public static function getRestoreAuthorizationResponse(Model $record): Response
    {
        return static::canEdit($record) ? Response::allow() : Response::deny();
    }

    public static function getRestoreAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }
}
