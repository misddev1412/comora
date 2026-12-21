<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\AccountActivity;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class AccountActivities extends AdministratorPage implements HasTable
{
    use InteractsWithTable;

    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    protected static string $permission = 'activity.view';

    protected static ?string $title = 'Nhật ký tài khoản';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.account-activities';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('accounts')->label('Về danh sách tài khoản')->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')->outlined()->url(UserResource::getUrl())
                ->visible(fn (): bool => UserResource::canViewAny()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])
            ->query(AccountActivity::query())
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i:s', self::TIMEZONE),
                TruncatedTextColumn::make('actor_name')->label('Người thao tác')
                    ->description(fn (AccountActivity $record): ?string => $record->actor_email)
                    ->searchable(['actor_name', 'actor_email'])
                    ->tooltip(fn (AccountActivity $record): string => implode(' · ', array_filter([$record->actor_name, $record->actor_email]))),
                TruncatedTextColumn::make('subject_name')->label('Đối tượng')
                    ->state(fn (AccountActivity $record): string => $record->subject_name ?? $record->subject_email ?? '—')
                    ->description(fn (AccountActivity $record): ?string => $record->subject_type === 'role'
                        ? 'Vai trò · '.($record->details['key'] ?? '')
                        : ($record->subject_name !== null ? $record->subject_email : 'Không khớp tài khoản nào'))
                    ->searchable(['subject_name', 'subject_email'])
                    ->tooltip(fn (AccountActivity $record): string => implode(' · ', array_filter([$record->subject_name, $record->subject_email]))),
                TextColumn::make('event')->label('Thao tác')->badge()
                    ->formatStateUsing(fn (string $state): string => AccountActivity::EVENTS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'login_failed', 'deleted', 'deactivated', 'role_deleted' => 'danger',
                        'sessions_revoked', 'logout_others', 'mfa_reset', 'mfa_disabled' => 'warning',
                        'login' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('role_before')->label('Vai trò trước')
                    ->formatStateUsing(fn (AccountActivity $record): ?string => $record->roleLabel('before'))->placeholder('—'),
                TextColumn::make('role_after')->label('Vai trò sau')
                    ->formatStateUsing(fn (AccountActivity $record): ?string => $record->roleLabel('after'))->placeholder('—'),
                TruncatedTextColumn::make('details')->label('Chi tiết')
                    ->state(fn (AccountActivity $record): ?string => $record->detailsSummary())
                    ->placeholder('—'),
                TextColumn::make('ip_address')->label('IP')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label('Thao tác')->multiple()->options(AccountActivity::EVENTS),
                SelectFilter::make('subject_type')->label('Đối tượng')->options(AccountActivity::SUBJECT_TYPES),
                SelectFilter::make('category')->label('Nhóm')
                    ->options([
                        'sign_in' => 'Đăng nhập',
                        'security' => 'Bảo mật tài khoản',
                        'changes' => 'Thay đổi tài khoản & vai trò',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'sign_in' => $query->whereIn('event', AccountActivity::SIGN_IN_EVENTS),
                        'security' => $query->whereIn('event', ['mfa_enabled', 'mfa_disabled', 'mfa_reset', 'sessions_revoked', 'logout_others']),
                        'changes' => $query->whereNotIn('event', [...AccountActivity::SIGN_IN_EVENTS, 'mfa_enabled', 'mfa_disabled', 'mfa_reset', 'sessions_revoked', 'logout_others']),
                        default => $query,
                    }),
                Filter::make('created_at')->label('Thời gian')
                    ->schema([
                        DatePicker::make('from')->label('Từ ngày'),
                        DatePicker::make('until')->label('Đến ngày'),
                    ])
                    // Bounds are converted to UTC so the created_at index is used.
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query
                            ->where('created_at', '>=', Carbon::parse($date, self::TIMEZONE)->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query
                            ->where('created_at', '<', Carbon::parse($date, self::TIMEZONE)->addDay()->startOfDay()->utc()))),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Chưa có hoạt động tài khoản');
    }
}
