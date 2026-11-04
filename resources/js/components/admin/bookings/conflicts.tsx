import { Button } from '@/components/ui/button';
import { TriangleAlert } from 'lucide-react';

/** The clashes the server found for an exact time, with a way to go ahead anyway. */
export function ConflictNotice({
    conflicts,
    onOverride,
    action = 'Book anyway',
    processing,
}: {
    conflicts?: string;
    onOverride: () => void;
    action?: string;
    processing?: boolean;
}) {
    if (!conflicts) return null;

    return (
        <div role="alert" className="rounded-2xl bg-amber-50 p-4 text-sm text-amber-950">
            <p className="flex items-center gap-2 font-semibold">
                <TriangleAlert aria-hidden="true" className="size-4 shrink-0" />
                That time clashes
            </p>
            <ul className="mt-2 list-disc space-y-1 pl-5">
                {conflicts.split('\n').map((reason) => (
                    <li key={reason}>{reason}</li>
                ))}
            </ul>
            <Button
                type="button"
                variant="outline"
                onClick={onOverride}
                disabled={processing}
                className="mt-3 rounded-full border-amber-300 bg-white"
            >
                {action}
            </Button>
        </div>
    );
}
