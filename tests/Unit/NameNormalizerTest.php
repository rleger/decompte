<?php

namespace Tests\Unit;

use App\Services\NameNormalizer;
use PHPUnit\Framework\TestCase;

class NameNormalizerTest extends TestCase
{
    public function test_normalize_ignores_case_accents_hyphens_and_spacing(): void
    {
        $n = new NameNormalizer();

        $this->assertSame('LAMBERT LOIC', $n->normalize(' Lambert  Loïc '));
        $this->assertSame($n->normalize('FAVRE-ROCHAT Magali'), $n->normalize('FAVRE- ROCHAT Magali'));
        $this->assertSame($n->normalize("D'ANGELO Léa"), $n->normalize('D’Angelo Lea'));
    }

    public function test_starts_with_name_respects_word_boundaries(): void
    {
        $n = new NameNormalizer();

        $this->assertTrue($n->startsWithName('DUPONT Marie La Croix (Lutry)', 'DUPONT Marie'));
        $this->assertTrue($n->startsWithName('MEYER Anne', 'MEYER Anne'));
        $this->assertFalse($n->startsWithName('MARTINS Paula Lausanne', 'MARTIN Paula'));
        $this->assertFalse($n->startsWithName('DUPONT Marielle Bex', 'DUPONT Marie'));
    }

    public function test_match_does_not_confuse_relatives(): void
    {
        $n = new NameNormalizer();

        $this->assertFalse($n->match('MOREL Sam', 'MOREL Nina'));
        $this->assertFalse($n->match('DURAND Anne', 'DURAND Line'));
        $this->assertTrue($n->match('FONTANELLA Clara', 'FONTANELA Clara'));
        $this->assertFalse($n->match('BERNARD Camille', 'BERNARD ROCHAT Julie'));
        $this->assertTrue($n->match('ROSSIER Nadine', 'VAN DAMME ROSSIER Nadine'));
    }
}
