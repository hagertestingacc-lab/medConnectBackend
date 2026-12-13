<?php

namespace App\Http\Resources;

use App\Models\Chat\Conversation;
use App\Models\SupplierPart\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierProfileSummaryResource extends JsonResource
{
    private ?array $conversationIds;

    public function __construct($resource, ?array $conversationIds = null)
    {
        parent::__construct($resource);
        $this->conversationIds = $conversationIds;
    }

    public function toArray(Request $request): array
    {
        $supplier = $this->resource;

        return [
            'id' => $supplier->id,
            'allUser_id' => $supplier->user_table_id,
            'company_name' => $supplier->company_name,
            'company_image_url' => $supplier->company_image_url,
            'certificate_name' => $supplier->certificate_name,
            'conversation_id' => $this->resolveConversationId($supplier, $request),
        ];
    }

    private function resolveConversationId(Supplier $supplier, Request $request): ?int
    {
        $user = $request->user();
        $userId = $supplier->user_table_id;

        if (!$user || !$userId) {
            return null;
        }

        $conversationIds = $this->conversationIds
            ?? Conversation::mapExistingIds($user->id, [$userId]);

        return $conversationIds[$userId] ?? null;
    }
}
