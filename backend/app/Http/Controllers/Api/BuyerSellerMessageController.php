<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BuyerSellerConversation;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BuyerSellerMessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureMember($user->role);

        $conversations = BuyerSellerConversation::query()
            ->where(function (Builder $query) use ($user) {
                $query->where('buyer_id', $user->id)
                    ->orWhereHas('shop', fn (Builder $shopQuery) => $shopQuery->where('user_id', $user->id));
            })
            ->with([
                'buyer:id,name',
                'shop:id,user_id,name,slug,status,suspended_at',
                'shop.user:id,name,status',
                'latestMessage:id,conversation_id,sender_id,body,image_path,image_original_name,created_at',
            ])
            ->withCount([
                'messages as unread_count' => fn (Builder $query) => $query
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(function (BuyerSellerConversation $conversation) use ($user) {
                $isSeller = $conversation->shop->user_id === $user->id;
                $otherParty = $isSeller ? $conversation->buyer : $conversation->shop->user;

                return [
                    'id' => $conversation->id,
                    'shop' => [
                        'id' => $conversation->shop->id,
                        'name' => $conversation->shop->name,
                        'slug' => $conversation->shop->slug,
                    ],
                    'can_send' => $conversation->shop->isAvailable()
                        && $conversation->shop->user?->status === 'active',
                    'other_party' => [
                        'id' => $otherParty->id,
                        'name' => $otherParty->name,
                    ],
                    'role' => $isSeller ? 'seller' : 'buyer',
                    'latest_message' => $conversation->latestMessage ? [
                        'body' => $conversation->latestMessage->body,
                        'has_image' => (bool) $conversation->latestMessage->image_path,
                    ] : null,
                    'unread_count' => $conversation->unread_count,
                    'updated_at' => $conversation->updated_at,
                ];
            });

        return response()->json(['data' => $conversations]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureMember($user->role);
        $validated = $request->validate([
            'shop_id' => ['required', 'integer', 'exists:shops,id'],
        ]);
        $shop = Shop::query()->with('user:id,status')->findOrFail($validated['shop_id']);

        if (! $shop->isAvailable() || $shop->user?->status !== 'active') {
            return response()->json(['message' => 'Toko ini sedang tidak tersedia untuk chat.'], 409);
        }

        if ($shop->user_id === $user->id) {
            return response()->json(['message' => 'Kamu tidak dapat memulai chat dengan tokomu sendiri.'], 422);
        }

        $conversation = BuyerSellerConversation::query()->firstOrCreate([
            'buyer_id' => $user->id,
            'shop_id' => $shop->id,
        ]);

        return response()->json([
            'conversation' => ['id' => $conversation->id],
        ], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function messages(Request $request, int $conversationId): JsonResponse
    {
        $user = $request->user();
        $this->ensureMember($user->role);
        $conversation = BuyerSellerConversation::query()
            ->with('shop:id,user_id')
            ->findOrFail($conversationId);
        $this->ensureParticipant($conversation, $user->id, $conversation->shop->user_id);

        $after = $request->integer('after');
        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $query = $conversation->messages()->with('sender:id,name');
        if ($request->filled('after')) {
            $query->where('id', '>', $after)->orderBy('id');
        } else {
            $query->latest('id');
        }

        $messages = $query->limit(100)->get();
        if (! $request->filled('after')) {
            $messages = $messages->reverse()->values();
        }

        return response()->json([
            'data' => $messages->map(fn ($message) => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'sender_name' => $message->sender->name,
                'is_mine' => $message->sender_id === $user->id,
                'body' => $message->body,
                'image_url' => $message->image_path
                    ? route('messages.image', [$conversationId, $message->id], false)
                    : null,
                'image_name' => $message->image_original_name,
                'read_at' => $message->read_at,
                'created_at' => $message->created_at,
            ]),
        ]);
    }

    public function send(Request $request, int $conversationId): JsonResponse
    {
        $user = $request->user();
        $this->ensureMember($user->role);
        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $body = trim($validated['message'] ?? '');
        if ($body === '' && ! $request->hasFile('image')) {
            throw ValidationException::withMessages([
                'message' => ['Tulis pesan atau lampirkan foto.'],
            ]);
        }

        $conversation = BuyerSellerConversation::query()
            ->with('shop.user:id,status')
            ->findOrFail($conversationId);
        $this->ensureParticipant($conversation, $user->id, $conversation->shop->user_id);

        if (! $conversation->shop->isAvailable() || $conversation->shop->user?->status !== 'active') {
            return response()->json(['message' => 'Chat sementara tidak dapat mengirim pesan karena toko tidak aktif.'], 409);
        }

        $image = $request->file('image');
        $path = $image?->store('buyer-seller-messages/'.$conversation->id, 'local');
        try {
            $message = $conversation->messages()->create([
                'sender_id' => $user->id,
                'body' => $body,
                'image_path' => $path,
                'image_mime_type' => $image?->getMimeType(),
                'image_original_name' => $image
                    ? mb_substr(basename($image->getClientOriginalName()), 0, 255)
                    : null,
            ]);
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        $conversation->touch();
        $message->load('sender:id,name');

        return response()->json([
            'message' => [
                'id' => $message->id,
                'sender_id' => $message->sender_id,
                'sender_name' => $message->sender->name,
                'is_mine' => true,
                'body' => $message->body,
                'image_url' => $message->image_path
                    ? route('messages.image', [$conversationId, $message->id], false)
                    : null,
                'image_name' => $message->image_original_name,
                'read_at' => $message->read_at,
                'created_at' => $message->created_at,
            ],
        ], 201);
    }

    public function image(Request $request, int $conversationId, int $messageId)
    {
        $user = $request->user();
        $this->ensureMember($user->role);
        $conversation = BuyerSellerConversation::query()
            ->with('shop:id,user_id')
            ->findOrFail($conversationId);
        $this->ensureParticipant($conversation, $user->id, $conversation->shop->user_id);
        $message = $conversation->messages()->findOrFail($messageId);
        abort_unless($message->image_path, 404);

        return Storage::disk('local')->response(
            $message->image_path,
            $message->image_original_name,
            [
                'Content-Type' => $message->image_mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline',
        );
    }

    private function ensureMember(string $role): void
    {
        abort_unless($role === 'member', 403, 'Fitur chat hanya tersedia untuk member dan penjual.');
    }

    private function ensureParticipant(BuyerSellerConversation $conversation, int $userId, int $shopOwnerId): void
    {
        abort_unless(
            $conversation->buyer_id === $userId || $shopOwnerId === $userId,
            404,
            'Percakapan tidak ditemukan.'
        );
    }
}
