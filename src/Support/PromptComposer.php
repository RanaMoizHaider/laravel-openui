<?php

namespace RMH\OpenUI\Support;

class PromptComposer
{
    public static function combine(string $base, string $openUI, string $placement): string
    {
        return match ($placement) {
            'prepend' => $openUI."\n\n".$base,
            default => $base."\n\n".$openUI,
        };
    }
}
