<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentDesk\Models\Label;

class LabelResource extends Resource
{
    protected static ?string $model = Label::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-price-tag-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Desk';

    protected static ?string $navigationLabel = 'Labels';

    protected static ?string $modelLabel = 'label';

    protected static ?string $pluralModelLabel = 'Labels';

    protected static ?string $slug = 'bloxent-desk-labels';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Name')->required()->maxLength(60)->placeholder('Regular'),
            Select::make('look')->label('Dot')->options(Label::LOOKS)->default('plain')->required()->native(false),
            Section::make('Comes by itself')->description('Leave all of it empty to give the label by hand. With more than one, all have to be true.')->columnSpanFull()->columns(3)->schema([
                TextInput::make('paid')->label('Paid so far, at least')->numeric()->minValue(0)->suffix((string) config('settings.default_currency')),
                TextInput::make('days')->label('Customer for so many days')->integer()->minValue(0)->maxValue(20000),
                TextInput::make('late')->label('Bills that are late now')->integer()->minValue(1)->maxValue(1000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('No labels yet')->emptyStateDescription('A word on a customer that your team sees at once: Regular, Pays late, Partner.')->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('look')->label('Dot')->formatStateUsing(fn (string $state): string => Label::LOOKS[$state] ?? $state),
                TextColumn::make('how')->label('Who has it')->wrap()->state(fn (Label $record): string => $record->byItself() ? implode(', ', array_filter([$record->paid !== null ? 'paid '.rtrim(rtrim(number_format($record->paid, 2), '0'), '.').' '.config('settings.default_currency') : null, $record->days !== null ? "customer for $record->days days" : null, $record->late !== null ? "$record->late late ".($record->late === 1 ? 'bill' : 'bills') : null])) : $record->users()->count().' by hand'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => LabelResource\Pages\ManageLabels::route('/')];
    }
}
