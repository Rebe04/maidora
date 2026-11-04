import { isActiveHref, type AdminNavGroup } from '@/components/admin/admin-nav';
import { SPRING } from '@/components/site/motion';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { Link, usePage } from '@inertiajs/react';
import { m } from 'motion/react';

export function NavMain({ groups }: { groups: AdminNavGroup[] }) {
    const page = usePage();
    const allHrefs = groups.flatMap((group) => group.items.map((item) => item.href));

    return groups.map((group) => (
        <SidebarGroup key={group.label} className="px-2 py-1">
            <SidebarGroupLabel className="text-sidebar-foreground/55 tracking-[0.16em] uppercase">{group.label}</SidebarGroupLabel>
            <SidebarMenu>
                {group.items.map((item) => {
                    const active = isActiveHref(item.href, page.url, allHrefs);

                    return (
                        <SidebarMenuItem key={item.href} className="relative">
                            {active && (
                                <m.span
                                    layoutId="admin-nav-active"
                                    transition={SPRING}
                                    className="bg-teal absolute top-1.5 bottom-1.5 -left-2 w-1 rounded-full group-data-[collapsible=icon]:hidden"
                                />
                            )}
                            <SidebarMenuButton asChild isActive={active} tooltip={item.title}>
                                <Link href={item.href} prefetch>
                                    <item.icon />
                                    <span>{item.title}</span>
                                    {item.count ? (
                                        <span className="bg-teal-deep ml-auto inline-flex min-w-5 items-center justify-center rounded-full px-1.5 text-[0.7rem] leading-5 font-semibold text-white tabular-nums group-data-[collapsible=icon]:hidden">
                                            {item.count > 99 ? '99+' : item.count}
                                            <span className="sr-only"> new</span>
                                        </span>
                                    ) : null}
                                    {item.count ? (
                                        <span
                                            aria-hidden="true"
                                            className="bg-teal absolute top-1.5 right-1.5 hidden size-2 rounded-full group-data-[collapsible=icon]:block"
                                        />
                                    ) : null}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    ));
}
