<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Script extends Model
{
    public const TYPES = [
        'sambutan' => 'Sambutan',
        'mc' => 'Naskah MC',
        'doa' => 'Doa',
    ];

    protected $fillable = ['event_id', 'type', 'content', 'version', 'is_ai'];

    public static function cleanDraftContent(string $content): string
    {
        return str_replace(['*', '#'], '', $content);
    }

    /**
     * @param array{arabic:string,latin:string,meaning:string} $sections
     */
    public static function formatPrayerSections(array $sections): string
    {
        return "TEKS ARAB:\n{$sections['arabic']}\n\nLATIN:\n{$sections['latin']}\n\nARTINYA:\n{$sections['meaning']}";
    }

    /**
     * @return array{arabic:string,latin:string,meaning:string}|null
     */
    public static function parsePrayerSections(string $content): ?array
    {
        if (! preg_match('/\ATEKS ARAB:\r?\n(.*?)\r?\n\r?\nLATIN:\r?\n(.*?)\r?\n\r?\nARTINYA:\r?\n(.*)\z/su', $content, $matches)) {
            return null;
        }

        return [
            'arabic' => $matches[1],
            'latin' => $matches[2],
            'meaning' => $matches[3],
        ];
    }

    protected function casts(): array
    {
        return ['is_ai' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
