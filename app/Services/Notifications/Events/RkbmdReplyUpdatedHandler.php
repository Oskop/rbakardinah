<?php

namespace App\Services\Notifications\Events;

class RkbmdReplyUpdatedHandler extends RkbmdRepliedHandler
{
    public function eventKey(): string
    {
        return 'rkbmd.reply_updated';
    }
}
