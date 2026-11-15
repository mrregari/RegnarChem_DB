<?php

namespace Tests\Unit;

use App\Support\ReagentEffectPresenter as P;
use PHPUnit\Framework\TestCase;

class ReagentEffectPresenterTest extends TestCase
{
    protected function setUp(): void
    {
        P::$reagentNames = ['Ethanol' => 'этанол']; // без обращения к базе
    }

    public function test_digestion_satiate(): void
    {
        $r = P::parse('[Digestion] Effect: Satiate');
        $this->assertSame('ingest', $r['section']);
        $this->assertSame('Насыщение', $r['text']);
        $this->assertStringNotContainsString('[', $r['text']);
    }

    public function test_adds_reagent_with_decimal_comma(): void
    {
        $this->assertSame('Добавляет 0,3 ед. этанол', P::parse('[Digestion] Adds 0.3u Ethanol')['text']);
    }

    public function test_surface_multiplier(): void
    {
        $r = P::parse('Tile: Ignites spilled reagent (x1.35 temperature)');
        $this->assertSame('surface', $r['section']);
        $this->assertStringContainsString('×1,35', $r['text']);
    }

    public function test_contact(): void
    {
        $r = P::parse('On touch: Ignites target [Touch]');
        $this->assertSame('contact', $r['section']);
        $this->assertSame('Поджигает цель', $r['text']);
    }

    public function test_damage_and_heal_with_condition_and_chance(): void
    {
        $r = P::parse('[Bloodstream] Deals Poison 0.1 (if Ethanol > 15u, MetabolizerTypeCondition) @4%');
        $this->assertSame('Наносит: токсины 0,1', $r['text']);
        $this->assertSame('шанс 4%', $r['chance']);
        $this->assertCount(2, $r['conditions']);
        $this->assertSame('Лечит: физический урон 3 (равномерно), ожоги 1,25', P::parse('[Digestion] Heals Brute 3 (even) Heals Burn 1.25')['text'] ?? 'x') ;
    }

    public function test_negative_and_signed_values(): void
    {
        $this->assertSame('Изменяет температуру тела: −2500', P::parse('[Digestion] Temp -2500')['text']);
        $this->assertSame('Кровотечение: −1', P::parse('[Medicine] Bleed -1')['text']);
    }

    public function test_empty_effect_is_dropped(): void
    {
        $this->assertNull(P::parse('[Digestion] Effect:'));
        $this->assertNull(P::parse('   '));
    }

    public function test_duplicates_are_removed(): void
    {
        $r = P::build(['[Digestion] Effect: Satiate', '[Digestion] Effect: Satiate']);
        $this->assertSame(1, $r['total']);
    }

    public function test_unknown_effect_is_kept_verbatim(): void
    {
        $r = P::build(['[Bloodstream] Effect: SomeNewEffect']);
        $this->assertSame('unknown', $r['sections'][0]['key']);
        $this->assertSame('[Bloodstream] Effect: SomeNewEffect', $r['sections'][0]['items'][0]['raw']);
    }

    public function test_no_technical_markers_in_known_text(): void
    {
        $r = P::build(['[Digestion] Effect: Satiate', 'On touch: Ignites target [Touch]', 'Tile: Extinguishes fires on wet tiles']);
        foreach ($r['summary'] as $i) {
            $this->assertDoesNotMatchRegularExpression('/\[(Digestion|Touch|Bloodstream)\]|Effect:/', $i['text']);
        }
    }

    public function test_catalog_chips_are_short_and_signed(): void
    {
        $r = P::build(['[Bloodstream] Deals Poison 0.1', '[Digestion] Heals Burn 3', '[Digestion] Adds 0.3u Ethanol']);
        $chips = array_column($r['summary'], 'chip');
        $this->assertContains('+0,1 Токсины', $chips);
        $this->assertContains('−3 Ожоги', $chips);
        $this->assertContains('+0,3 ед. Этанол', $chips);
    }
}
