<?php

namespace Tests\Unit;

use App\Support\AiConversationInterpreter;
use App\Support\AiConversationState;
use App\Support\AiRecommendationReadiness;
use App\Support\AiUrgentConcernDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiClarificationMemoryTest extends TestCase
{
    public function test_vague_pain_is_not_ready_for_a_specialty(): void
    {
        $facts = AiConversationInterpreter::interpret(AiConversationState::empty(), 'Masakit po.');

        $this->assertSame('other', $facts->concernKind);
        $this->assertFalse($facts->hasUsableDuration());
        $this->assertFalse($facts->hasUsableLocation());
        $this->assertFalse($this->readiness()->isReady($facts));
    }

    #[DataProvider('sufficientThroatFollowUps')]
    public function test_later_throat_details_are_remembered_and_stop_the_question_list(string $followUp): void
    {
        $facts = AiConversationInterpreter::interpret($this->afterLocationQuestion(), $followUp);

        $this->assertSame('throat', $facts->concernKind);
        $this->assertSame('throat', $facts->bodyLocation);
        $this->assertTrue($facts->hasUsableDuration());
        $this->assertTrue($facts->hasTopic(AiConversationInterpreter::TOPIC_DURATION));
        $this->assertTrue($facts->hasTopic(AiConversationInterpreter::TOPIC_ASSOCIATED));
        $this->assertContains('breathing_difficulty', $facts->denied);
        $this->assertNotContains('breathing difficulty', $facts->associated);
        $this->assertNull($facts->missingPriority);
        $this->assertTrue($this->readiness()->isReady($facts));
    }

    public function test_denied_fever_does_not_become_a_new_fever_concern(): void
    {
        $facts = AiConversationInterpreter::interpret(
            $this->afterLocationQuestion(),
            'Sa lalamunan po, dalawang araw na. Wala ring lagnat, at kaya ko namang lumunok.',
        );

        $this->assertSame('throat', $facts->concernKind);
        $this->assertContains('fever', $facts->denied);
        $this->assertContains('able to swallow', $facts->associated);
        $this->assertTrue($facts->hasTopic(AiConversationInterpreter::TOPIC_ASSOCIATED));
        $this->assertNull($facts->missingPriority);
    }

    public function test_negated_breathing_difficulty_is_not_an_emergency_phrase(): void
    {
        $detector = new AiUrgentConcernDetector;

        $this->assertFalse($detector->isUrgent('Sa lalamunan po, dalawang araw na. Wala naman akong hirap sa paghinga.'));
        $this->assertTrue($detector->isUrgent('Nahihirapan akong huminga.'));
    }

    public function test_multiple_positive_symptoms_stay_unresolved_until_one_is_primary(): void
    {
        $facts = AiConversationInterpreter::interpret(
            AiConversationState::empty(),
            'Masakit ang ulo ko at masakit din ang lalamunan ko.',
        );

        $this->assertSame('multiple', $facts->concernKind);
        $this->assertFalse($this->readiness()->isReady($facts));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sufficientThroatFollowUps(): array
    {
        return [
            'filipino' => ['Sa lalamunan po, dalawang araw na. Wala naman akong hirap sa paghinga.'],
            'english' => ['It is my throat. It has hurt for two days. I am not having trouble breathing.'],
            'taglish' => ['Two days na masakit throat ko. Wala naman akong hirap sa paghinga.'],
        ];
    }

    private function afterLocationQuestion(): AiConversationState
    {
        return new AiConversationState(
            turns: [
                ['role' => 'user', 'content' => 'Masakit po.'],
                ['role' => 'assistant', 'content' => 'Saan po ito nararamdaman?'],
            ],
            openingConcern: 'Masakit po.',
            clarificationCount: 1,
            askedQuestions: ['Saan po ito nararamdaman?'],
            replyLanguage: 'filipino',
        );
    }

    private function readiness(): AiRecommendationReadiness
    {
        return new AiRecommendationReadiness;
    }
}
