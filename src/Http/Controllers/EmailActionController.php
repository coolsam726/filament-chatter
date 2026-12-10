<?php

declare(strict_types=1);

namespace FilamentChatter\Http\Controllers;

use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Models\Message;
use FilamentChatter\Support\ActorRef;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailActionController
{
    public function view(Request $request, Message $message): RedirectResponse | Response
    {
        abort_unless($request->hasValidSignature(), 403);
        $record = $message->subject;

        if ($record instanceof Model && auth()->check()) {
            $url = $this->recordUrl($record);

            if ($url !== null) {
                return redirect($url.'#message-'.$message->id);
            }
        }

        return response($message->body ?? '');
    }

    public function follow(Request $request, Message $message): RedirectResponse
    {
        return $this->changeFollow($request, $message, true);
    }

    public function unfollow(Request $request, Message $message): RedirectResponse
    {
        return $this->changeFollow($request, $message, false);
    }

    protected function changeFollow(Request $request, Message $message, bool $follow): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $recipient = $request->query('recipient');
        $record = $message->subject;

        if (is_string($recipient) && str_contains($recipient, '|') && $record instanceof Model) {
            [$type, $id] = explode('|', $recipient, 2);
            $actor = ActorRef::find(['type' => $type, 'id' => $id]);

            if ($actor instanceof Model) {
                if ($follow) {
                    $record->chatter()->subscribe($actor);
                } else {
                    $record->chatter()->unsubscribe($actor);
                }
            }
        }

        return redirect()->back(fallback: url('/'));
    }

    protected function recordUrl(Model $record): ?string
    {
        $resource = ChatterRegistry::resource($record);

        if ($resource === null || ! method_exists($resource, 'getUrl')) {
            return null;
        }

        try {
            return $resource::getUrl('edit', ['record' => $record]);
        } catch (\Throwable) {
            return null;
        }
    }
}
