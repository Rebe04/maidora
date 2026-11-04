import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { Command } from 'cmdk';
import { ExternalLink, LogOut, Search } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { useAdminNav } from './admin-nav';

const OPEN_EVENT = 'admin:open-command-palette';

/** Opens the palette from anywhere (e.g. the header search button). */
export function openCommandPalette() {
    window.dispatchEvent(new Event(OPEN_EVENT));
}

function PaletteItem({ onSelect, icon, children }: { onSelect: () => void; icon: ReactNode; children: ReactNode }) {
    return (
        <Command.Item
            onSelect={onSelect}
            className="text-ink data-[selected=true]:bg-mint data-[selected=true]:text-teal-deep flex cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-sm"
        >
            <span className="bg-linen text-teal-deep flex size-8 items-center justify-center rounded-lg">{icon}</span>
            {children}
        </Command.Item>
    );
}

export function CommandPalette() {
    const [open, setOpen] = useState(false);
    const groups = useAdminNav();

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                setOpen((value) => !value);
            }
        };
        const onOpen = () => setOpen(true);

        window.addEventListener('keydown', onKeyDown);
        window.addEventListener(OPEN_EVENT, onOpen);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener(OPEN_EVENT, onOpen);
        };
    }, []);

    const run = (action: () => void) => {
        setOpen(false);
        action();
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="border-line bg-paper top-[20%] translate-y-0 gap-0 overflow-hidden rounded-[1.25rem] p-0 sm:max-w-xl [&>button]:hidden">
                <DialogTitle className="sr-only">Search the admin</DialogTitle>
                <DialogDescription className="sr-only">Jump to a page or run an action.</DialogDescription>
                <Command loop className="flex flex-col">
                    <div className="border-line flex items-center gap-3 border-b px-4">
                        <Search className="text-ink-soft size-4" />
                        <Command.Input
                            placeholder="Search pages and actions…"
                            className="text-ink placeholder:text-ink-soft/60 h-14 flex-1 bg-transparent text-[0.95rem] outline-none"
                        />
                        <kbd className="border-line text-ink-soft rounded-md border px-1.5 py-0.5 text-[0.7rem]">Esc</kbd>
                    </div>
                    <Command.List className="max-h-80 overflow-y-auto p-2">
                        <Command.Empty className="text-ink-soft px-3 py-8 text-center text-sm">Nothing matches that search.</Command.Empty>

                        {groups.map((group) => (
                            <Command.Group
                                key={group.label}
                                heading={group.label}
                                className="[&_[cmdk-group-heading]]:text-ink-soft [&_[cmdk-group-heading]]:px-3 [&_[cmdk-group-heading]]:pt-2 [&_[cmdk-group-heading]]:pb-1 [&_[cmdk-group-heading]]:text-[0.7rem] [&_[cmdk-group-heading]]:font-semibold [&_[cmdk-group-heading]]:tracking-[0.16em] [&_[cmdk-group-heading]]:uppercase"
                            >
                                {group.items.map((item) => (
                                    <PaletteItem
                                        key={item.href}
                                        icon={<item.icon className="size-4" />}
                                        onSelect={() => run(() => router.visit(item.href))}
                                    >
                                        {item.title}
                                    </PaletteItem>
                                ))}
                            </Command.Group>
                        ))}

                        <Command.Group
                            heading="Actions"
                            className="[&_[cmdk-group-heading]]:text-ink-soft [&_[cmdk-group-heading]]:px-3 [&_[cmdk-group-heading]]:pt-2 [&_[cmdk-group-heading]]:pb-1 [&_[cmdk-group-heading]]:text-[0.7rem] [&_[cmdk-group-heading]]:font-semibold [&_[cmdk-group-heading]]:tracking-[0.16em] [&_[cmdk-group-heading]]:uppercase"
                        >
                            <PaletteItem
                                icon={<ExternalLink className="size-4" />}
                                onSelect={() => run(() => window.open('/', '_blank', 'noopener'))}
                            >
                                View website
                            </PaletteItem>
                            <PaletteItem icon={<LogOut className="size-4" />} onSelect={() => run(() => router.post(route('logout')))}>
                                Log out
                            </PaletteItem>
                        </Command.Group>
                    </Command.List>
                </Command>
            </DialogContent>
        </Dialog>
    );
}
