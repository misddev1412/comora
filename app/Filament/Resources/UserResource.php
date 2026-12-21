<?php

namespace App\Filament\Resources;

use App\Admin\PermissionGrants;
use App\Admin\Security\UserSessions;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\AccountActivity;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class UserResource extends Resource
{
    public const ADMIN_GUARD_LOCK_KEY = 79191202;

    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'Tài khoản';

    protected static ?string $pluralModelLabel = 'Tài khoản quản trị';

    protected static ?string $navigationLabel = 'Tài khoản';

    protected static string|UnitEnum|null $navigationGroup = 'Cài đặt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function isProtectedAdmin(?User $record, ?User $actor = null): bool
    {
        if ($record === null || ! $record->is_admin) {
            return false;
        }

        $actor ??= Filament::auth()->user();

        if ($actor instanceof User && $actor->is($record)) {
            return true;
        }

        return User::isLastActiveAdmin($record);
    }

    public static function actor(): ?User
    {
        $actor = Filament::auth()->user();

        return $actor instanceof User ? $actor : null;
    }

    public static function actorIsAdmin(): bool
    {
        return static::actor()?->is_admin === true;
    }

    /** Self-deactivation and deactivating the last active administrator are refused. */
    public static function deactivationError(User $record, ?User $actor): ?string
    {
        if ($actor !== null && $actor->is($record)) {
            return 'Bạn không thể tự vô hiệu hóa tài khoản của chính mình.';
        }

        if (User::isLastActiveAdmin($record)) {
            return 'Không thể vô hiệu hóa quản trị viên cuối cùng đang hoạt động.';
        }

        return null;
    }

    public static function deleteRecordWithGuard(User $record): bool
    {
        $actor = Filament::auth()->user();

        $result = DB::transaction(function () use ($record, $actor): string {
            DB::select('SELECT pg_advisory_xact_lock(?)', [static::ADMIN_GUARD_LOCK_KEY]);

            $fresh = User::find($record->getKey());

            if ($fresh === null) {
                return 'missing';
            }

            if ($actor instanceof User && $actor->is($fresh)) {
                return 'self';
            }

            if (User::isLastActiveAdmin($fresh)) {
                return 'last_admin';
            }

            if (! PermissionGrants::canManageUser($actor instanceof User ? $actor : null, $fresh)) {
                return 'forbidden';
            }

            if (! $fresh->delete()) {
                return 'failed';
            }

            AccountActivity::record($fresh, 'deleted', $actor, $fresh->adminRole(), null);

            return 'deleted';
        });

        if ($result === 'self') {
            Notification::make()
                ->title('Bạn không thể tự xóa tài khoản của chính mình.')
                ->danger()
                ->send();

            return false;
        }

        if ($result === 'forbidden') {
            Notification::make()
                ->title('Bạn không có quyền xóa tài khoản này.')
                ->danger()
                ->send();

            return false;
        }

        if ($result === 'last_admin') {
            Notification::make()
                ->title('Không thể xóa quản trị viên cuối cùng.')
                ->danger()
                ->send();

            return false;
        }

        return $result === 'deleted';
    }

    /** Security actions apply to other accounts the actor may manage; one's own account uses the profile page. */
    public static function canManageSecurityOf(User $record): bool
    {
        $actor = static::actor();

        return $actor !== null && ! $actor->is($record) && $actor->can('update', $record);
    }

    public static function forceLogoutAction(): Action
    {
        return Action::make('forceLogout')
            ->label('Buộc đăng xuất')
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Buộc đăng xuất tài khoản?')
            ->modalDescription('Mọi phiên đăng nhập của tài khoản này (kể cả “Ghi nhớ đăng nhập”) sẽ kết thúc ngay. Người dùng có thể đăng nhập lại bằng mật khẩu.')
            ->modalSubmitActionLabel('Buộc đăng xuất')
            ->visible(fn (User $record): bool => static::canManageSecurityOf($record))
            ->action(function (User $record): void {
                abort_unless(static::canManageSecurityOf($record), 403);

                UserSessions::revokeAll($record, static::actor());

                Notification::make()->title('Đã đăng xuất tài khoản khỏi mọi thiết bị.')->success()->send();
            });
    }

    public static function resetMultiFactorAction(): Action
    {
        return Action::make('resetMultiFactor')
            ->label('Đặt lại xác thực 2 lớp')
            ->icon(Heroicon::OutlinedKey)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Đặt lại xác thực hai lớp?')
            ->modalDescription('Ứng dụng xác thực và mã khôi phục hiện tại của tài khoản sẽ bị gỡ. Người dùng cần thiết lập lại từ trang hồ sơ.')
            ->modalSubmitActionLabel('Đặt lại')
            ->visible(fn (User $record): bool => $record->hasMultiFactorAuthentication() && static::canManageSecurityOf($record))
            ->action(function (User $record): void {
                abort_unless(static::canManageSecurityOf($record), 403);

                DB::transaction(function () use ($record): void {
                    $record->forceFill([
                        'app_authentication_secret' => null,
                        'app_authentication_recovery_codes' => null,
                    ])->save();

                    AccountActivity::record($record, 'mfa_reset', static::actor(), null, null);
                });

                Notification::make()->title('Đã đặt lại xác thực hai lớp.')->success()->send();
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin tài khoản')
                ->columns(['sm' => 2])
                ->schema([
                    TextInput::make('name')
                        ->label('Họ và tên')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(User::class, 'email', ignoreRecord: true)
                        ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $normalized = strtolower(trim((string) $value));

                            if ($normalized === '') {
                                return;
                            }

                            $exists = User::query()
                                ->whereRaw('LOWER(email) = ?', [$normalized])
                                ->when($record !== null, fn ($query) => $query->whereKeyNot($record->getKey()))
                                ->exists();

                            if ($exists) {
                                $fail(__('validation.unique', ['attribute' => 'email']));
                            }
                        })
                        ->dehydrateStateUsing(fn (?string $state): ?string => $state !== null ? strtolower(trim($state)) : null),
                    Toggle::make('is_admin')
                        ->label('Quyền quản trị')
                        ->inline(false)
                        ->default(false)
                        ->live()
                        ->visible(fn (): bool => static::actorIsAdmin())
                        ->disabled(fn (?User $record): bool => static::isProtectedAdmin($record))
                        ->helperText(function (?User $record): string {
                            if ($record !== null && $record->is_admin) {
                                $actor = Filament::auth()->user();

                                if ($actor instanceof User && $actor->is($record)) {
                                    return 'Bạn không thể tự gỡ quyền quản trị của chính mình.';
                                }

                                if (User::isLastActiveAdmin($record)) {
                                    return 'Đây là quản trị viên duy nhất nên không thể gỡ quyền quản trị.';
                                }
                            }

                            return 'Cấp toàn quyền quản trị và quản lý tài khoản.';
                        })
                        ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if ($record === null || ! $record->is_admin || (bool) $value) {
                                return;
                            }

                            $actor = Filament::auth()->user();

                            if ($actor instanceof User && $actor->is($record)) {
                                $fail('Bạn không thể tự gỡ quyền quản trị của chính mình.');

                                return;
                            }

                            if (User::isLastActiveAdmin($record)) {
                                $fail('Không thể gỡ quyền quản trị của quản trị viên cuối cùng.');
                            }
                        }),
                    Select::make('staff_role')
                        ->label('Vai trò nhân viên')
                        ->options(fn (): array => PermissionGrants::assignableRoles(static::actor()))
                        ->in(fn (): array => array_keys(PermissionGrants::assignableRoles(static::actor())))
                        ->placeholder('Không có quyền vào admin')
                        ->helperText(fn (): ?string => static::actorIsAdmin() ? null : 'Chỉ hiển thị các vai trò không vượt quá quyền của bạn.')
                        ->visible(fn (Get $get): bool => ! $get('is_admin')),
                    Toggle::make('is_active')
                        ->label('Đang hoạt động')
                        ->inline(false)
                        ->default(true)
                        ->disabled(fn (?User $record): bool => $record !== null && $record->isActive()
                            && static::deactivationError($record, static::actor()) !== null)
                        ->helperText(fn (?User $record): string => ($record !== null && $record->isActive()
                            ? static::deactivationError($record, static::actor())
                            : null) ?? 'Tài khoản bị vô hiệu hóa không thể đăng nhập và bị đăng xuất ngay.')
                        ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if ($record !== null && $record->isActive() && ! (bool) $value
                                && ($error = static::deactivationError($record, static::actor())) !== null) {
                                $fail($error);
                            }
                        }),
                ]),
            Section::make('Mật khẩu')
                ->columns(['sm' => 2])
                ->schema([
                    TextInput::make('password')
                        ->label('Mật khẩu')
                        ->password()
                        ->revealable()
                        ->rule(Password::default())
                        ->maxLength(72)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->confirmed()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText(fn (string $operation): string => $operation === 'create'
                            ? 'Tối thiểu 12 ký tự, gồm chữ hoa, chữ thường và chữ số.'
                            : 'Để trống nếu không muốn đổi mật khẩu. Mật khẩu mới cần tối thiểu 12 ký tự, gồm chữ hoa, chữ thường và chữ số.'),
                    TextInput::make('password_confirmation')
                        ->label('Xác nhận mật khẩu')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation, Get $get): bool => $operation === 'create' || filled($get('password')))
                        ->dehydrated(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])
            ->modifyQueryUsing(fn ($query) => $query->with('role'))
            ->columns([
                TruncatedTextColumn::make('name')
                    ->label('Họ và tên')
                    ->searchable()
                    ->sortable(),
                TruncatedTextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('is_admin')
                    ->label('Vai trò')
                    ->badge()
                    ->formatStateUsing(fn (User $record): string => $record->adminRoleLabel())
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('is_active')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Đang hoạt động' : 'Đã vô hiệu hóa')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('mfa')
                    ->label('Xác thực 2 lớp')
                    ->badge()
                    ->state(fn (User $record): bool => $record->hasMultiFactorAuthentication())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Đã bật' : 'Chưa bật')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('last_login_at')
                    ->label('Đăng nhập gần nhất')
                    ->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')
                    ->placeholder('Chưa đăng nhập')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i', 'Asia/Ho_Chi_Minh')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_admin')
                    ->label('Quyền quản trị')
                    ->placeholder('Tất cả')
                    ->trueLabel('Quản trị viên')
                    ->falseLabel('Người dùng thường'),
                SelectFilter::make('staff_role')
                    ->label('Vai trò nhân viên')
                    ->options(fn (): array => Role::options()),
                TernaryFilter::make('is_active')
                    ->label('Trạng thái')
                    ->placeholder('Tất cả')
                    ->trueLabel('Đang hoạt động')
                    ->falseLabel('Đã vô hiệu hóa'),
            ])
            ->recordActions([
                EditAction::make()->label('Chỉnh sửa'),
                static::forceLogoutAction(),
                static::resetMultiFactorAction(),
                DeleteAction::make()
                    ->label('Xóa')
                    ->modalHeading('Xóa tài khoản?')
                    ->modalDescription('Tài khoản này sẽ bị xóa vĩnh viễn.')
                    ->modalSubmitActionLabel('Xóa tài khoản')
                    ->using(fn (User $record): bool => static::deleteRecordWithGuard($record)),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
