<?php

namespace App\Models\Chat;

use App\Models\AllUserPart\AllUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $fillable = ['participant_one', 'participant_two', 'last_message_at'];

    public function messages()
    {
        return $this->hasMany(Message::class)->orderBy('created_at', 'asc');
    }

    public function userOne()
    {
        return $this->belongsTo(AllUser::class, 'participant_one');
    }

    public function userTwo()
    {
        return $this->belongsTo(AllUser::class, 'participant_two');
    }

    public function otherUser($currentUserId)
    {
        return  $this->participant_one == $currentUserId
            ? $this->userTwo
            : $this->userOne;
    }

    /**
     * @param iterable<int|string|null> $otherUserIds
     * @return array<int|string, int|string|null>
     */
    public static function mapExistingIds(int|string $currentUserId, iterable $otherUserIds): array
    {
        $otherUserIds = collect($otherUserIds)
            ->filter(fn ($id) => $id !== null)
            ->unique()
            ->values();

        if ($otherUserIds->isEmpty()) {
            return [];
        }

        $conversations = self::query()
            ->where(function (Builder $query) use ($currentUserId, $otherUserIds) {
                $query->where('participant_one', $currentUserId)
                    ->whereIn('participant_two', $otherUserIds);
            })
            ->orWhere(function (Builder $query) use ($currentUserId, $otherUserIds) {
                $query->where('participant_two', $currentUserId)
                    ->whereIn('participant_one', $otherUserIds);
            })
            ->orderBy('id')
            ->get(['id', 'participant_one', 'participant_two']);

        $conversationIds = [];

        foreach ($conversations as $conversation) {
            $otherUserId = (string) $conversation->participant_one === (string) $currentUserId
                ? $conversation->participant_two
                : $conversation->participant_one;

            if (! array_key_exists($otherUserId, $conversationIds)) {
                $conversationIds[$otherUserId] = $conversation->id;
            }
        }

        return $conversationIds;
    }

    // Find existing conversation or create one (always sorts IDs to avoid duplicates)
    public static function findOrCreate($userOneId, $userTwoId)
    {
        $ids = [$userOneId, $userTwoId];
        sort($ids);

        return self::firstOrCreate([
            'participant_one' => $ids[0],
            'participant_two' => $ids[1],
        ]);
    }
}
