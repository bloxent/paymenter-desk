<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentDesk\Models\Topic;

class TopicResource extends Resource
{
    protected static ?string $model = Topic::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-list-unordered';

    protected static string|\UnitEnum|null $navigationGroup = 'Desk';

    protected static ?string $navigationLabel = 'Topics';

    protected static ?string $modelLabel = 'topic';

    protected static ?string $pluralModelLabel = 'Topics';

    protected static ?string $slug = 'bloxent-desk-topics';

    protected static ?int $navigationSort = 4;

    private const array LANGUAGES = ['en' => 'English', 'ar' => 'Arabic', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian', 'zh' => 'Chinese'];

    public static function form(Schema $schema): Schema
    {
        $report = fn (Get $get): bool => $get('kind') === 'report';
        $departments = array_values((array) config('settings.ticket_departments'));

        return $schema->columns(2)->components([
            Select::make('kind')->label('Page')->options(['contact' => 'Contact', 'report' => 'Reports'])->required()->default('report')->live()->native(false)->disabledOn('edit'),
            Toggle::make('is_on')->label('On')->default(true)->inline(false),
            Tabs::make('words')->columnSpanFull()->tabs(array_map(fn (string $code, string $name): Tabs\Tab => Tabs\Tab::make($name)->schema([
                TextInput::make("names.$code")->label('Name')->maxLength(120)->placeholder(fn (?Topic $record): string => $record?->code ? (string) __("bxdesk::t.k_$record->code", [], $code) : 'Something breaks our rules')->requiredWithoutAll($code === 'en' ? fn (?Topic $record): array => $record?->code ? ['kind'] : array_map(fn (string $other): string => "names.$other", array_keys(array_diff_key(self::LANGUAGES, ['en' => 1]))) : []),
                TextInput::make("hints.$code")->label('What helps you to know')->maxLength(300),
            ]), array_keys(self::LANGUAGES), self::LANGUAGES)),
            Select::make('department')->label('Department of the ticket')->options(array_combine($departments, $departments))->native(false)->placeholder('The first one')->visible(fn (Get $get): bool => ! $report($get)),
            TextInput::make('hours')->label('Hours the customer has to answer')->integer()->minValue(0)->maxValue(2160)->default(48)->required()->helperText('You can change it in every case.')->visible($report),
            Toggle::make('pauses')->label('Pause the service when no answer comes')->helperText('Only suggested. You see it before you write to the customer.')->visible($report),
            Toggle::make('urgent')->label('Urgent')->helperText('Stands on top of the list.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->reorderable('sort')->defaultSort('sort')->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Name')->state(fn (Topic $record): string => $record->called('en')),
                TextColumn::make('kind')->label('Page')->state(fn (Topic $record): string => $record->kind === 'report' ? 'Reports' : 'Contact'),
                TextColumn::make('hours')->label('Time to answer')->state(fn (Topic $record): string => $record->kind === 'report' ? $record->hours.' h'.($record->pauses ? ', then pause' : '') : ''),
                TextColumn::make('is_on')->label('On')->state(fn (Topic $record): string => $record->is_on ? 'Yes' : 'No'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->modalDescription('Cases about it stay, without a topic.')]);
    }

    public static function getPages(): array
    {
        return ['index' => TopicResource\Pages\ManageTopics::route('/')];
    }
}
