import { type ServiceIconName } from '@/types/site';
import { Building2, CalendarCheck, House, KeyRound, Leaf, PartyPopper, Repeat, ShowerHead, Sofa, Sparkles, type LucideIcon } from 'lucide-react';

export const SERVICE_ICONS: Record<ServiceIconName, LucideIcon> = {
    repeat: Repeat,
    'calendar-check': CalendarCheck,
    'key-round': KeyRound,
    'party-popper': PartyPopper,
    sparkles: Sparkles,
    house: House,
    'building-2': Building2,
    leaf: Leaf,
    sofa: Sofa,
    'shower-head': ShowerHead,
};
