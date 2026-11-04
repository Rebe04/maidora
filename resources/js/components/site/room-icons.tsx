import { cn } from '@/lib/utils';
import { type RoomKey } from '@/types/content';
import { type ComponentProps, type ReactNode } from 'react';

/*
 * Maidora's own room icons: drawn on Lucide's 24px grid with the same
 * 1.75 stroke, so they sit naturally beside the rest of the iconography.
 */

type IconProps = ComponentProps<'svg'>;

function RoomIcon({ className, children, ...props }: IconProps & { children: ReactNode }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.75}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            className={cn('size-5', className)}
            {...props}
        >
            {children}
        </svg>
    );
}

/** A lidded pot with a curl of steam. */
export function KitchenIcon(props: IconProps) {
    return (
        <RoomIcon {...props}>
            <path d="M4 11h16" />
            <path d="M5 11v6a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3v-6" />
            <path d="M2.5 13H5M19 13h2.5" />
            <path d="M12 11V9.5" />
            <path d="M9.5 3.5c-.8.9.8 1.6 0 2.5M14.5 3.5c-.8.9.8 1.6 0 2.5" />
        </RoomIcon>
    );
}

/** A clawfoot bath with its tap. */
export function BathroomIcon(props: IconProps) {
    return (
        <RoomIcon {...props}>
            <path d="M3 12h18v1.5A5.5 5.5 0 0 1 15.5 19h-7A5.5 5.5 0 0 1 3 13.5z" />
            <path d="M7.5 19 6.5 21M16.5 19l1 2" />
            <path d="M6 12V6a2 2 0 0 1 3.7-1" />
            <path d="M9.5 7.5h2.5" />
        </RoomIcon>
    );
}

/** A made bed with its pillow. */
export function BedroomIcon(props: IconProps) {
    return (
        <RoomIcon {...props}>
            <path d="M3 19V6" />
            <path d="M3 14h18v5" />
            <path d="M21 14v-2.5A2.5 2.5 0 0 0 18.5 9H11v5" />
            <circle cx="7" cy="11.5" r="1.75" />
        </RoomIcon>
    );
}

/** A mop over floorboards. */
export function FloorsIcon(props: IconProps) {
    return (
        <RoomIcon {...props}>
            <path d="M15.5 2.5 11 12" />
            <path d="M7 12h8l1.5 4h-11z" />
            <path d="M7.5 16 7 18.5M11 16v2.5M14.5 16l.5 2.5" />
            <path d="M3 21.5h18" />
        </RoomIcon>
    );
}

/** The house, with the Maidora sparkle inside. */
export function WholeHomeIcon(props: IconProps) {
    return (
        <RoomIcon {...props}>
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9v11h14V9" />
            <path
                d="M12 11.5c.3 1.6 1 2.3 2.5 2.5-1.5.2-2.2.9-2.5 2.5-.3-1.6-1-2.3-2.5-2.5 1.5-.2 2.2-.9 2.5-2.5z"
                fill="currentColor"
                strokeWidth={1}
            />
        </RoomIcon>
    );
}

export const ROOM_ICONS: Record<RoomKey, (props: IconProps) => ReactNode> = {
    kitchen: KitchenIcon,
    bathroom: BathroomIcon,
    living: BedroomIcon,
    floors: FloorsIcon,
    whole: WholeHomeIcon,
};
