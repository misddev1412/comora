<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\AccountActivity;
use App\Models\User;
use BackedEnum;
use Closure;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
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

        return User::where('is_admin', true)->whereKeyNot($record->getKey())->doesntExist();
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

            if ($fresh->is_admin && User::where('is_admin', true)->whereKeyNot($fresh->getKey())->doesntExist()) {
                return 'last_admin';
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

        if ($result === 'last_admin') {
            Notification::make()
                ->title('Không thể xóa quản trị viên cuối cùng.')
                ->danger()
                ->send();

            return false;
        }

        return $result === 'deleted';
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
                        ->disabled(fn (?User $record): bool => static::isProtectedAdmin($record))
                        ->helperText(function (?User $record): string {
                            if ($record !== null && $record->is_admin) {
                                $actor = Filament::auth()->user();

                                if ($actor instanceof User && $actor->is($record)) {
                                    return 'Bạn không thể tự gỡ quyền quản trị của chính mình.';
                                }

                                if (User::where('is_admin', true)->whereKeyNot($record->getKey())->doesntExist()) {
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

                            if (User::where('is_admin', true)->whereKeyNot($record->getKey())->doesntExist()) {
                                $fail('Không thể gỡ quyền quản trị của quản trị viên cuối cùng.');
                            }
                        }),
                    Select::make('staff_role')
                        ->label('Vai trò nhân viên')
                        ->options(User::STAFF_ROLES)
                        ->in(array_keys(User::STAFF_ROLES))
                        ->placeholder('Không có quyền vào admin')
                        ->visible(fn (Get $get): bool => ! $get('is_admin')),
                ]),
            Section::make('Mật khẩu')
                ->columns(['sm' => 2])
                ->schema([
                    TextInput::make('password')
                        ->label('Mật khẩu')
                        ->password()
                        ->revealable()
                        ->minLength(12)
                        ->maxLength(72)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->confirmed()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText(fn (string $operation): string => $operation === 'create'
                            ? 'Tối thiểu 12 ký tự.'
                            : 'Để trống nếu không muốn đổi mật khẩu.'),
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
            ])
            ->recordActions([
                EditAction::make()->label('Chỉnh sửa'),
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
