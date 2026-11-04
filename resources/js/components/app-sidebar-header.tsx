import { openCommandPalette } from '@/components/admin/command-palette';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';
import { Search } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    return (
        <header className="border-line/70 flex h-16 shrink-0 items-center justify-between gap-3 border-b px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-6">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <button
                type="button"
                onClick={openCommandPalette}
                className="border-line bg-paper text-ink-soft hover:border-teal/60 hover:text-ink flex h-9 cursor-pointer items-center gap-2 rounded-full border px-3 text-sm transition-colors"
            >
                <Search className="size-4" />
                <span className="hidden sm:inline">Search</span>
                <kbd className="border-line hidden rounded-md border px-1.5 text-[0.7rem] sm:inline">Ctrl K</kbd>
            </button>
        </header>
    );
}
