<?php

namespace App\Enums;

enum SupportHandledBy: string
{
    case None = 'none';
    case Ai = 'ai';
    case Human = 'human';
    case Mixed = 'mixed';
}