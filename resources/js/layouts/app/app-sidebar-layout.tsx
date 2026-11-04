import { CommandPalette } from '@/components/admin/command-palette';
import { FlashToaster } from '@/components/admin/flash-toaster';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { EASE_OUT, MotionProvider } from '@/components/site/motion';
import { type BreadcrumbItem } from '@/types';
import { m } from 'motion/react';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <MotionProvider>
            <AppShell variant="sidebar">
                <AppSidebar />
                <AppContent variant="sidebar">
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                    <m.div
                        initial={{ opacity: 0, y: 10 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.4, ease: EASE_OUT }}
                        className="flex flex-1 flex-col"
                    >
                        {children}
                    </m.div>
                </AppContent>
                <CommandPalette />
                <FlashToaster />
            </AppShell>
        </MotionProvider>
    );
}
