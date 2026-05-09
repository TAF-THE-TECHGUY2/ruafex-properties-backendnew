import { Monitor, Moon, Sun } from 'lucide-react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const appearanceOptions: Array<{
    value: Appearance;
    label: string;
    description: string;
    icon: typeof Sun;
}> = [
    {
        value: 'light',
        label: 'Light mode',
        description: 'Bright, clean admin workspace',
        icon: Sun,
    },
    {
        value: 'dark',
        label: 'Dark mode',
        description: 'Low-glare workspace for longer sessions',
        icon: Moon,
    },
    {
        value: 'system',
        label: 'System',
        description: 'Follow your device preference',
        icon: Monitor,
    },
];

export function AppearanceSwitcher() {
    const { appearance, resolvedAppearance, updateAppearance } = useAppearance();

    const ActiveIcon =
        appearance === 'system'
            ? Monitor
            : resolvedAppearance === 'dark'
              ? Moon
              : Sun;

    const activeLabel =
        appearance === 'system'
            ? 'System'
            : resolvedAppearance === 'dark'
              ? 'Dark'
              : 'Light';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="h-10 rounded-xl border-slate-200 bg-white/90 px-3 text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100 dark:hover:bg-slate-900"
                >
                    <ActiveIcon className="size-4" />
                    <span className="hidden sm:inline">{activeLabel} mode</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72 rounded-2xl p-2">
                <DropdownMenuLabel className="px-2 py-2">
                    Theme
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuRadioGroup
                    value={appearance}
                    onValueChange={(value) =>
                        updateAppearance(value as Appearance)
                    }
                >
                    {appearanceOptions.map((option) => {
                        const Icon = option.icon;

                        return (
                            <DropdownMenuRadioItem
                                key={option.value}
                                value={option.value}
                                className="items-start rounded-xl px-8 py-3"
                            >
                                <Icon className="mt-0.5 size-4" />
                                <div className="grid gap-0.5">
                                    <span className="font-medium text-slate-950 dark:text-slate-100">
                                        {option.label}
                                    </span>
                                    <span className="text-xs leading-5 text-slate-500 dark:text-slate-400">
                                        {option.description}
                                    </span>
                                </div>
                            </DropdownMenuRadioItem>
                        );
                    })}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
