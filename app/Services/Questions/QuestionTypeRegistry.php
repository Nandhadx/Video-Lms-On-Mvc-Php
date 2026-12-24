<?php
declare(strict_types=1);
namespace App\Services\Questions;

/** Maps question_types.slug => handler. All seven types are registered. */
final class QuestionTypeRegistry
{
    private static ?array $handlers = null;

    private static function all(): array
    {
        return self::$handlers ??= [
            'text_options'       => new OptionsQuestionHandler('text_options',       ['question_image' => 'none',     'option_text' => 'required', 'option_image' => 'none',     'panel' => 'options']),
            'image_text_options' => new OptionsQuestionHandler('image_text_options', ['question_image' => 'required', 'option_text' => 'required', 'option_image' => 'none',     'panel' => 'options']),
            'image_options'      => new OptionsQuestionHandler('image_options',      ['question_image' => 'optional', 'option_text' => 'optional', 'option_image' => 'required', 'panel' => 'options']),
            'text_image_options' => new OptionsQuestionHandler('text_image_options', ['question_image' => 'optional', 'option_text' => 'optional', 'option_image' => 'optional', 'panel' => 'options']),
            'hotspot'            => new HotspotQuestionHandler(),
            'puzzle'             => new PuzzleQuestionHandler(),
            'draw'               => new DrawQuestionHandler(),
        ];
    }

    public static function for(?string $slug): ?QuestionTypeInterface { return self::all()[$slug ?? ''] ?? null; }
    public static function slugs(): array { return array_keys(self::all()); }
}
