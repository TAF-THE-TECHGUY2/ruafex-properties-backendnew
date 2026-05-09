import type { ReactNode } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';

export function AdminMetricCard({
    label,
    value,
    delta,
    icon,
    tone = 'blue',
}: {
    label: string;
    value: string | number;
    delta?: string;
    icon?: ReactNode;
    tone?: 'blue' | 'green' | 'orange' | 'red';
}) {
    const toneClass =
        tone === 'green'
            ? 'bg-emerald-50 text-emerald-600'
            : tone === 'orange'
              ? 'bg-amber-50 text-amber-600'
              : tone === 'red'
                ? 'bg-rose-50 text-rose-600'
                : 'bg-indigo-50 text-indigo-600';

    return (
        <Card className="premium-panel">
            <CardContent className="flex items-start justify-between gap-4 p-4">
                <div className="space-y-1.5">
                    <p className="text-xs font-medium uppercase tracking-[0.18em] text-slate-400">
                        {label}
                    </p>
                    <p className="text-2xl font-semibold tracking-tight text-slate-950">
                        {value}
                    </p>
                    {delta ? (
                        <p className="text-xs text-slate-500">{delta}</p>
                    ) : null}
                </div>
                {icon ? (
                    <div className={cn('rounded-xl p-2.5', toneClass)}>
                        {icon}
                    </div>
                ) : null}
            </CardContent>
        </Card>
    );
}
