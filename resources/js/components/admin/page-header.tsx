import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function AdminPageHeader({
    title,
    description,
    actions,
    className,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col gap-4 md:flex-row md:items-start md:justify-between', className)}>
            <div className="space-y-1.5">
                <h2 className="text-[1.65rem] font-semibold tracking-tight text-slate-950">
                    {title}
                </h2>
                {description ? (
                    <p className="max-w-3xl text-sm leading-6 text-slate-500">
                        {description}
                    </p>
                ) : null}
            </div>
            {actions ? <div className="flex shrink-0 flex-wrap gap-3">{actions}</div> : null}
        </div>
    );
}
