<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TopicResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TopicResource;

class ManageTopics extends ManageRecords
{
    protected static string $resource = TopicResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
