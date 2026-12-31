<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\LabelResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\LabelResource;

class ManageLabels extends ManageRecords
{
    protected static string $resource = LabelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
