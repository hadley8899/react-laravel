<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'status' => $this->status,
            'total_spent' => $this->total_spent,
            'tags' => TagResource::collection($this->tags),
            'custom_variables' => $this->customVariableValues
                ->loadMissing('variable:id,uuid,key,friendly_name')      // eager – 1 query
                ->mapWithKeys(fn ($row) => [
                    $row->variable->uuid => $row->value,                 // uuid => value
                ]),
            'created_at' => $this->created_at->toDateTimeString(),
            'updated_at' => $this->updated_at->toDateTimeString(),
        ];
    }
}
