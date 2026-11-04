import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import {
    BriefcaseBusiness,
    Building2,
    CalendarCheck,
    CalendarCog,
    CalendarDays,
    ClipboardList,
    Contact,
    Files,
    Images,
    LayoutDashboard,
    Mail,
    MapPin,
    MessageCircleQuestion,
    Newspaper,
    SlidersHorizontal,
    Sparkles,
    Tag,
    UserRound,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';

export interface AdminNavItem {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Only shown to the owner (business settings, users…). */
    ownerOnly?: boolean;
    /** Which inbox's "new" count shows as a badge. */
    badge?: InboxKey;
    /** Filled in by `useAdminNav` from `badge`. */
    count?: number;
}

export type InboxKey = 'quotes' | 'messages' | 'applications' | 'bookings';

export interface AdminNavGroup {
    label: string;
    items: AdminNavItem[];
}

const ADMIN_NAV: AdminNavGroup[] = [
    {
        label: 'Overview',
        items: [{ title: 'Dashboard', href: '/admin', icon: LayoutDashboard }],
    },
    {
        label: 'Inbox',
        items: [
            { title: 'Quote requests', href: '/admin/quotes', icon: ClipboardList, badge: 'quotes' },
            { title: 'Messages', href: '/admin/messages', icon: Mail, badge: 'messages' },
            { title: 'Job applications', href: '/admin/applications', icon: BriefcaseBusiness, badge: 'applications' },
        ],
    },
    {
        label: 'Bookings',
        items: [
            { title: 'Calendar', href: '/admin/bookings/calendar', icon: CalendarDays },
            { title: 'Bookings', href: '/admin/bookings', icon: CalendarCheck, badge: 'bookings' },
            { title: 'Customers', href: '/admin/customers', icon: Contact },
        ],
    },
    {
        label: 'Content',
        items: [
            { title: 'Pages', href: '/admin/pages', icon: Files },
            { title: 'Services', href: '/admin/services', icon: Sparkles },
            { title: 'Prices', href: '/admin/prices', icon: Tag },
            { title: 'Blog', href: '/admin/blog', icon: Newspaper },
            { title: 'FAQs', href: '/admin/faqs', icon: MessageCircleQuestion },
            { title: 'Service areas', href: '/admin/service-areas', icon: MapPin },
            { title: 'Media', href: '/admin/media', icon: Images },
        ],
    },
    {
        label: 'Settings',
        items: [
            { title: 'Business details', href: '/admin/business', icon: Building2, ownerOnly: true },
            { title: 'Forms', href: '/admin/forms', icon: SlidersHorizontal, ownerOnly: true },
            { title: 'Online booking', href: '/admin/bookings/settings', icon: CalendarCog, ownerOnly: true },
            { title: 'Cleaners & hours', href: '/admin/crews', icon: UsersRound, ownerOnly: true },
            { title: 'Account', href: '/settings/profile', icon: UserRound },
        ],
    },
];

/** The admin navigation, filtered by what the current user may access. */
export function useAdminNav(): AdminNavGroup[] {
    const { auth, inbox } = usePage<SharedData>().props;

    return ADMIN_NAV.map((group) => ({
        ...group,
        items: group.items
            .filter((item) => !item.ownerOnly || auth.can.manageSettings)
            .map((item) => (item.badge ? { ...item, count: inbox?.[item.badge] ?? 0 } : item)),
    })).filter((group) => group.items.length > 0);
}

/**
 * `/admin` only matches itself; other items also match their sub-pages, unless
 * another item matches more closely (`/admin/bookings/calendar` isn't "Bookings").
 */
export function isActiveHref(href: string, currentUrl: string, allHrefs: string[] = []): boolean {
    const path = currentUrl.split(/[?#]/)[0];
    const matches = (candidate: string) => (candidate === '/admin' ? path === '/admin' : path === candidate || path.startsWith(`${candidate}/`));

    return matches(href) && !allHrefs.some((other) => other.length > href.length && other.startsWith(`${href}/`) && matches(other));
}
