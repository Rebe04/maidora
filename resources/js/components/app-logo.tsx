import { Sparkle } from '@/components/site/ui';

/** Admin wordmark: the logo's sparkle in a teal tile, plus "Maidora / Admin". */
export default function AppLogo() {
    return (
        <>
            <div className="bg-teal flex aspect-square size-8 items-center justify-center rounded-lg text-white">
                <Sparkle className="size-4" />
            </div>
            <div className="ml-1 grid flex-1 text-left leading-none">
                <span className="font-display truncate text-[1.05rem] font-medium tracking-[0.14em]">MAIDORA</span>
                <span className="text-sidebar-foreground/60 mt-1 truncate text-[0.6rem] font-semibold tracking-[0.3em] uppercase">Admin</span>
            </div>
        </>
    );
}
