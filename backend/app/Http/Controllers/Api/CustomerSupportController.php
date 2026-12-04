<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerSupportConversation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerSupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['member', 'admin'], true), 403);

        $query = CustomerSupportConversation::query()
            ->with(['buyer:id,name', 'latestMessage:id,conversation_id,sender_id,body,created_at'])
            ->withCount([
                'messages as unread_count' => fn (Builder $messages) => $messages
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('updated_at');

        if ($user->role === 'member') {
            $query->where('buyer_id', $user->id);
        } else {
            $this->ensureAdmin($user->role, $user->status);
        }

        $conversations = $query->limit(100)->get()->map(fn ($conversation) => [
            'id' => $conversation->id,
            'buyer' => [
                'id' => $conversation->buyer->id,
                'name' => $conversation->buyer->name,
            ],
            'latest_message' => $conversation->latestMessage?->body,
            'unread_count' => $conversation->unread_count,
            'updated_at' => $conversation->updated_at,
        ]);

        return response()->json(['data' => $conversations]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'member', 403);
        $conversation = CustomerSupportConversation::query()->firstOrCreate([
            'buyer_id' => $request->user()->id,
        ]);

        return response()->json([
            'conversation' => ['id' => $conversation->id],
        ], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function messages(Request $request, int $conversationId): JsonResponse
    {
        $user = $request->user();
        $conversation = CustomerSupportConversation::query()->findOrFail($conversationId);
        $this->authorizeConversation($user, $conversation);

        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $query = $conversation->messages()->with('sender:id,name');
        if ($request->filled('after')) {
            $query->where('id', '>', $request->integer('after'))->orderBy('id');
        } else {
            $query->orderBy('id');
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn ($message) => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'sender_name' => $message->sender->name,
                'is_mine' => $message->sender_id === $user->id,
                'body' => $message->body,
                'created_at' => $message->created_at,
            ]),
        ]);
    }

    public function send(Request $request, int $conversationId): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);
        $conversation = CustomerSupportConversation::query()->findOrFail($conversationId);
        $this->authorizeConversation($user, $conversation);
        $body = trim($validated['message']);
        abort_if($body === '', 422, 'Pesan tidak boleh kosong.');

        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'body' => $body,
        ]);
        $conversation->touch();

        return response()->json([
            'message' => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'sender_name' => $user->name,
                'is_mine' => true,
                'body' => $message->body,
                'created_at' => $message->created_at,
            ],
        ], 201);
    }

    private function authorizeConversation($user, CustomerSupportConversation $conversation): void
    {
        if ($user->role === 'admin') {
            $this->ensureAdmin($user->role, $user->status);

            return;
        }

        abort_unless(
            $user->role === 'member' && $conversation->buyer_id === $user->id,
            404,
            'Percakapan tidak ditemukan.',
        );
    }

    private function ensureAdmin(string $role, string $status): void
    {
        abort_unless($role === 'admin' && $status === 'active', 403);
    }
}
