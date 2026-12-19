<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Tables\TruncatedTextColumn;
use App\Models\AccountActivity;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AccountActivities extends AdministratorPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Nhật ký tài khoản';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.account-activities';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('accounts')->label('Về danh sách tài khoản')->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')->outlined()->url(UserResource::getUrl()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->extraAttributes(['class' => 'admin-fit-table'])
            ->query(AccountActivity::query())
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('d/m/Y H:i:s', 'Asia/Ho_Chi_Minh'),
                TruncatedTextColumn::make('actor_name')->label('Người thao tác')
                    ->description(fn (AccountActivity $record): ?string => $record->actor_email)
                    ->searchable(['actor_name', 'actor_email'])
                    ->tooltip(fn (AccountActivity $record): string => implode(' · ', array_filter([$record->actor_name, $record->actor_email]))),
                TruncatedTextColumn::make('subject_name')->label('Tài khoản')
                    ->description(fn (AccountActivity $record): string => $record->subject_email)
                    ->searchable(['subject_name', 'subject_email'])
                    ->tooltip(fn (AccountActivity $record): string => implode(' · ', array_filter([$record->subject_name, $record->subject_email]))),
                TextColumn::make('event')->label('Thao tác')->badge()
                    ->formatStateUsing(fn (string $state): string => AccountActivity::EVENTS[$state]),
                TextColumn::make('role_before')->label('Vai trò trước')
                    ->formatStateUsing(fn (string $state): string => User::roleLabel($state))->placeholder('—'),
                TextColumn::make('role_after')->label('Vai trò sau')
                    ->formatStateUsing(fn (string $state): string => User::roleLabel($state))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('event')->label('Thao tác')->options(AccountActivity::EVENTS),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Chưa có hoạt động tài khoản');
    }
}
