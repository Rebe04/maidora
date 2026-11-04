<?php

namespace App\Enums;

/** Icons a service can use; the React side maps each value to a lucide icon. */
enum ServiceIcon: string
{
    case Repeat = 'repeat';
    case CalendarCheck = 'calendar-check';
    case KeyRound = 'key-round';
    case PartyPopper = 'party-popper';
    case Sparkles = 'sparkles';
    case House = 'house';
    case Building = 'building-2';
    case Leaf = 'leaf';
    case Sofa = 'sofa';
    case ShowerHead = 'shower-head';
}
