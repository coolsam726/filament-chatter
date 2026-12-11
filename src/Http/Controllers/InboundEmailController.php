<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Http\Controllers;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InboundEmailController
{
    public function store(Request $request): JsonResponse
    {
        $token = (string) config('chatter.inbound_token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->header('X-Chatter-Token', '')), 403);

        $raw = $request->getContent();
        $message = Chatter::ingestEmail($raw);

        return response()->json([
            'posted' => $message?->id,
        ]);
    }

    public function bounce(Request $request, NotificationDispatcher $dispatcher): JsonResponse
    {
        $token = (string) config('chatter.inbound_token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->header('X-Chatter-Token', '')), 403);

        $dispatcher->recordBounce($request->integer('notification'), (string) $request->input('reason', 'Bounced'));

        return response()->json(['ok' => true]);
    }
}
