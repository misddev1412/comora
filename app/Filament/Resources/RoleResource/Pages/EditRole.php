<?php

namespace App\Filament\Resources\RoleResource\Pages;

use App\Filament\Resources\RoleResource;
use App\Models\AccountActivity;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected static ?string $title = 'Chỉnh sửa vai trò';

    public function getHeading(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [RoleResource::configureDeleteAction(DeleteAction::make()->label('Xóa vai trò'))];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, ...RoleResource::splitPermissions($data['permissions'] ?? [])];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RoleResource::mergePermissions($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $record */
        // The key is the users.staff_role foreign key: it never changes after creation.
        unset($data['key']);

        return DB::transaction(function () use ($record, $data): Role {
            $beforeName = $record->name;
            $beforePermissions = $record->permissions ?? [];

            $record->fill($data)->save();

            $afterPermissions = $record->permissions ?? [];
            $details = array_filter([
                'name' => $beforeName !== $record->name ? [$beforeName, $record->name] : null,
                'added' => array_values(array_diff($afterPermissions, $beforePermissions)),
                'removed' => array_values(array_diff($beforePermissions, $afterPermissions)),
            ]);

            if ($details !== [] || $record->wasChanged('description')) {
                AccountActivity::recordRole($record, 'role_updated', RoleResource::actor(), $details);
            }

            return $record;
        });
    }
}
