<?php

namespace App\Http\Resources;

use App\Models\Chat\Conversation;
use App\Models\SupplierPart\Supplier;
use Illuminate\Http\Request;

class DoctorProductResource extends ProductResource
{
    private ?array $conversationIds;

    public function __construct($resource, ?array $conversationIds = null)
    {
        parent::__construct($resource);
        $this->conversationIds = $conversationIds;
    }

    public function toArray(Request $request): array
    {
        $product = $this->resource;
        $supplier = $product->supplier;
        $productArray = $product->toArray();
        $productArray['supplier'] = array_merge($supplier?->toArray() ?? [], [
            'allUserId' => $supplier?->allUser?->id,
            'conversationId' => $this->resolveConversationId($supplier, $request),
        ]);

        return $productArray;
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
