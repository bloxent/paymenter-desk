<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TaskResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TaskResource;

class ManageTasks extends ManageRecords
{
    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data): array => $data + ['maker_id' => auth()->id()])];
    }
}
