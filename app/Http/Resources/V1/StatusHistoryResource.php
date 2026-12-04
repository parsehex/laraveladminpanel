<?php

namespace App\Http\Resources\V1;

use App\Models\InventoryStatusHistory;
use Illuminate\Http\Request;

/**
 * One status change in an item's history.
 *
 * @mixin InventoryStatusHistory
 */
class StatusHistoryResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $notes = $this->displayNotes();

        return [
            'status' => $this->status,
            'notes' => $notes === 'N/A' ? null : $notes,
            'parts_ordered' => $this->parts_ordered,
            'changed_by' => $this->whenLoaded('user', fn () => $this->user?->name),
            'via' => $this->viaApi() ? 'api' : 'admin_site',
            'api_token_name' => $this->api_token_name,
            'changed_at' => $this->timestamp($this->created_at),
        ];
    }
}
