<?php

namespace App\Filament\Resources;

use App\Admin\PermissionGrants;
use App\Admin\Permissions;
use App\Filament\Resources\RoleResource\Pages\CreateRole;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ManageRoles;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\AccountActivity;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class RoleResource extends Resource
{
    /** Values of users.staff_role that would collide with User::adminRole(). */
    public const RESERVED_KEYS = ['admin', 'none'];

    public const KEY_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    protected static ?string $model = Role::class;

    protected static ?string $modelLabel = 'Vai trò';

    protected static ?string $pluralModelLabel = 'Vai trò & phân quyền';

    protected static ?string $navigationLabel = 'Vai trò & phân quyền';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public static function actor(): ?User
    {
        $actor = Filament::auth()->user();

        return $actor instanceof User ? $actor : null;
    }

    /** Form field holding the permissions of one Permissions::GROUPS section. */
    public static function groupField(int $index): string
    {
        return 'permission_group_'.$index;
    }

    /** @return array<string, list<string>> form field => permissions of that section */
    public static function splitPermissions(array $permissions): array
    {
        $fields = [];

        foreach (array_values(Permissions::GROUPS) as $index => $group) {
            $fields[static::groupField($index)] = array_values(array_intersect(array_keys($group), $permissions));
        }

        return $fields;
    }

    /** Collapse the per-section checkbox lists into `permissions`, refusing anything the actor may not grant. */
    public static function mergePermissions(array $data): array
    {
        $permissions = [];

        foreach (array_keys(Permissions::GROUPS) as $index => $label) {
            $field = static::groupField($index);
            $selected = array_values(array_intersect(Permissions::keys(), (array) ($data[$field] ?? [])));
            unset($data[$field]);

            if (! PermissionGrants::canGrant(static::actor(), $selected)) {
                throw ValidationException::withMessages([
                    'data.'.$field => in_array(true, array_map(fn (string $key): bool => in_array($key, Permissions::ADMIN_ONLY, true), $selected), true)
                        ? 'Chỉ quản trị viên mới có thể cấp quyền quản lý tài khoản hoặc phân quyền.'
                        : 'Bạn không thể cấp quyền mà chính bạn không có.',
                ]);
            }

            $permissions = [...$permissions, ...$selected];
        }

        $data['permissions'] = $permissions;

        return $data;
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [];

        foreach (array_values(Permissions::GROUPS) as $index => $group) {
            $sections[] = CheckboxList::make(static::groupField($index))
                ->label(array_keys(Permissions::GROUPS)[$index])
                ->options($group)
                ->descriptions(array_combine(array_keys($group), array_keys($group)))
                ->disableOptionWhen(fn (string $value): bool => ! in_array($value, PermissionGrants::grantable(static::actor()), true))
                ->bulkToggleable()
                ->selectAllAction(fn (Action $action): Action => $action->label('Chọn tất cả'))
                ->deselectAllAction(fn (Action $action): Action => $action->label('Bỏ chọn tất cả'))
                ->columns(['sm' => 2])
                ->default([]);
        }

        return $schema->components([
            Section::make('Thông tin vai trò')
                ->columns(['sm' => 2])
                ->schema([
                    TextInput::make('name')
                        ->label('Tên vai trò')
                        ->required()
                        ->maxLength(100)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set, string $operation): void {
                            if ($operation === 'create' && blank($get('key'))) {
                                $set('key', rtrim(Str::limit(Str::slug((string) $state), 20, ''), '-'));
                            }
                        }),
                    TextInput::make('key')
                        ->label('Mã vai trò')
                        ->helperText(fn (string $operation): string => $operation === 'create'
                            ? 'Chữ thường không dấu, số và dấu gạch ngang. Không thể đổi sau khi tạo.'
                            : 'Mã vai trò không thể thay đổi.')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->maxLength(20)
                        ->regex(static::KEY_PATTERN)
                        ->notIn(static::RESERVED_KEYS)
                        ->unique(Role::class, 'key', ignoreRecord: true)
                        ->disabled(fn (string $operation): bool => $operation !== 'create')
                        ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                    Textarea::make('description')
                        ->label('Mô tả')
                        ->rows(2)
                        ->maxLength(500)
                        ->columnSpanFull(),
                ]),
            Section::make('Quyền')
                ->description(fn (): string => static::actor()?->is_admin === true
                    ? 'Quản trị viên luôn có toàn bộ quyền; danh sách này chỉ áp dụng cho nhân viên được gán vai trò.'
                    : 'Bạn chỉ có thể cấp những quyền mà chính bạn đang có.')
                ->schema($sections),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])
            ->modifyQueryUsing(fn ($query) => $query->withCount('users'))
            ->columns([
                TruncatedTextColumn::make('name')
                    ->label('Tên vai trò')
                    ->description(fn (Role $record): ?string => $record->description)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('key')
                    ->label('Mã')
                    ->fontFamily('mono')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('users_count')
                    ->label('Tài khoản')
                    ->sortable(),
                TextColumn::make('permissions')
                    ->label('Số quyền')
                    ->state(fn (Role $record): string => count($record->permissions ?? []).'/'.count(Permissions::keys()))
                    ->tooltip(fn (Role $record): string => implode(', ', array_map(Permissions::label(...), $record->permissions ?? [])) ?: 'Chưa có quyền nào'),
                TextColumn::make('is_system')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Hệ thống' : 'Tùy chỉnh')
                    ->color(fn (bool $state): string => $state ? 'info' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_system')
                    ->label('Loại vai trò')
                    ->placeholder('Tất cả')
                    ->trueLabel('Hệ thống')
                    ->falseLabel('Tùy chỉnh'),
            ])
            ->recordActions([
                EditAction::make()->label('Chỉnh sửa'),
                static::configureDeleteAction(DeleteAction::make()->label('Xóa')),
            ])
            ->defaultSort('id');
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalHeading('Xóa vai trò?')
            ->modalDescription('Vai trò này sẽ bị xóa vĩnh viễn.')
            ->modalSubmitActionLabel('Xóa vai trò')
            ->using(fn (Role $record): bool => static::deleteRecordWithGuard($record));
    }

    public static function deleteRecordWithGuard(Role $record): bool
    {
        try {
            $result = DB::transaction(function () use ($record): string {
                $fresh = Role::query()->whereKey($record->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    return 'missing';
                }

                if ($fresh->is_system) {
                    return 'system';
                }

                if ($fresh->users()->exists()) {
                    return 'in_use';
                }

                if (! $fresh->delete()) {
                    return 'failed';
                }

                AccountActivity::recordRole($fresh, 'role_deleted', static::actor(), ['permissions' => $fresh->permissions ?? []]);

                return 'deleted';
            });
        } catch (QueryException) {
            // A user was assigned to the role concurrently; the foreign key refused the delete.
            $result = 'in_use';
        }

        $message = match ($result) {
            'system' => 'Không thể xóa vai trò hệ thống.',
            'in_use' => 'Không thể xóa vai trò đang được gán cho tài khoản. Hãy chuyển các tài khoản sang vai trò khác trước.',
            default => null,
        };

        if ($message !== null) {
            Notification::make()->title($message)->danger()->send();
        }

        return $result === 'deleted';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
