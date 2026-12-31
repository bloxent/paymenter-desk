<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentDesk\Models\Task;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-list-check-3';

    protected static string|\UnitEnum|null $navigationGroup = 'Desk';

    protected static ?string $navigationLabel = 'To do';

    protected static ?string $modelLabel = 'thing to do';

    protected static ?string $pluralModelLabel = 'To do';

    protected static ?string $slug = 'bloxent-desk-tasks';

    protected static ?int $navigationSort = 2;

    private static function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxdesk.notes');
    }

    public static function canViewAny(): bool
    {
        return self::may();
    }

    public static function canCreate(): bool
    {
        return self::may();
    }

    public static function canEdit(Model $record): bool
    {
        return self::may();
    }

    public static function canDelete(Model $record): bool
    {
        return self::may();
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) (Task::due((int) auth()->id())->count() ?: '')) ?: null;
    }

    /** @return array<int, string> */
    private static function team(): array
    {
        return User::whereNotNull('role_id')->get()->filter(fn (User $one): bool => $one->hasPermission('admin.bxdesk.notes'))->mapWithKeys(fn (User $one): array => [$one->id => $one->name])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('What')->required()->maxLength(200)->columnSpanFull(),
            Textarea::make('text')->label('More about it')->rows(3)->maxLength(4000)->columnSpanFull(),
            DatePicker::make('due_on')->label('Until')->native(false)->requiredWith('again'),
            Select::make('again')->label('Comes again')->options(Task::AGAIN)->placeholder('No')->native(false),
            Select::make('staff_id')->label('Who does it')->options(fn (): array => self::team())->default(fn (): ?int => auth()->id())->placeholder('Whoever comes first')->native(false),
            Select::make('user_id')->label('For the customer')->searchable()->placeholder('Nobody')->native(false)
                ->getSearchResultsUsing(fn (string $search): array => User::where(fn ($q) => $q->where('email', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('first_name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('last_name', 'like', '%'.addcslashes($search, '%_\\').'%'))->limit(20)->get()->mapWithKeys(fn (User $one): array => [$one->id => "$one->name ($one->email)"])->all())
                ->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->name),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('Nothing to do')->emptyStateDescription('Write down what has to happen and until when. In the morning you get by email what is due.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'staff', 'matter'])->orderByRaw('done_at is not null')->orderByRaw('due_on is null')->orderBy('due_on'))
            ->columns([
                TextColumn::make('title')->label('What')->searchable()->wrap()->description(fn (Task $record): ?string => $record->text ? mb_strimwidth($record->text, 0, 120, ' ...') : null),
                TextColumn::make('due_on')->label('Until')->state(fn (Task $record): string => $record->done_at ? 'Done '.$record->done_at->diffForHumans() : ($record->due_on?->isoFormat('LL') ?? 'Any time'))->color(fn (Task $record): ?string => ! $record->done_at && $record->due_on?->isPast() && ! $record->due_on->isToday() ? 'danger' : null)->description(fn (Task $record): ?string => Task::AGAIN[$record->again] ?? null),
                TextColumn::make('staff')->label('Who')->state(fn (Task $record): string => $record->staff?->name ?? 'Whoever comes first'),
                TextColumn::make('for')->label('For')->state(fn (Task $record): string => $record->user?->name ?? '')->url(fn (Task $record): ?string => $record->user_id && \App\Admin\Resources\UserResource::canViewAny() ? \App\Admin\Resources\UserResource::getUrl('edit', ['record' => $record->user_id]) : null),
            ])
            ->filters([
                SelectFilter::make('is')->label('Show')->options(['open' => 'Open', 'mine' => 'Mine', 'done' => 'Done'])->default('open')->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'open' => $query->whereNull('done_at'), 'mine' => $query->whereNull('done_at')->where('staff_id', auth()->id()), 'done' => $query->whereNotNull('done_at'), default => $query,
                }),
            ])
            ->recordActions([
                Action::make('done')->label('Done')->visible(fn (Task $record): bool => ! $record->done_at)->action(fn (Task $record) => $record->done()),
                EditAction::make(), DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => TaskResource\Pages\ManageTasks::route('/')];
    }
}
