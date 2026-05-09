import { cn } from '@/lib/utils';

type Props = {
    compact?: boolean;
    className?: string;
};

export default function AppLogo({ compact = false, className }: Props) {
    if (compact) {
        return (
            <div className={cn('flex items-center', className)}>
                <div className="flex h-10 w-12 items-center justify-center rounded-xl bg-indigo-600 px-2 shadow-sm">
                    <img
                        src="/assets/raulfex-logo.png"
                        alt="Raulfex"
                        className="h-5 w-auto object-contain brightness-[12]"
                    />
                </div>
            </div>
        );
    }

    return (
        <div className={cn('flex min-w-0 items-center gap-3', className)}>
            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-600 shadow-sm">
                <img
                    src="/assets/raulfex-logo.png"
                    alt="Raulfex Properties"
                    className="h-5 w-auto object-contain brightness-[12]"
                />
            </div>
            <div className="grid min-w-0 flex-1 text-left leading-tight">
                <span className="truncate text-sm font-semibold text-sidebar-foreground">
                    Homey Admin
                </span>
                <span className="truncate text-[11px] text-sidebar-foreground/60">
                    Raulfex Properties
                </span>
            </div>
        </div>
    );
}
