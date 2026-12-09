<?php

namespace App\Enums;

/** Grado de furca (Hamp). «0» = sin compromiso de furca detectado. */
enum PerioFurcation: string
{
    case None = '0';
    case One = 'I';
    case Two = 'II';
    case Three = 'III';
}
