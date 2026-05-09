import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Compass, ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function LegacyAdminCutover({
    sectionLabel,
    sourcePath,
    suggestedWorkspace,
    notes,
}: {
    section: string;
    sectionLabel: string;
    sourcePath: string | null;
    suggestedWorkspace: {
        href: string;
        label: string;
    };
    notes: string[];
}) {
    return (
        <>
            <Head title={`${sectionLabel} moved`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <Card className="border-slate-200/80 shadow-sm">
                    <CardHeader>
                        <div className="flex flex-wrap items-center gap-3">
                            <Badge variant="outline" className="border-amber-200 bg-amber-50 text-amber-800">
                                Legacy Route
                            </Badge>
                            <Badge variant="outline" className="border-slate-200 bg-white text-slate-700">
                                React admin retired
                            </Badge>
                        </div>
                        <CardTitle className="mt-2 text-3xl tracking-tight text-slate-950">
                            {sectionLabel} moved out of the old admin
                        </CardTitle>
                        <CardDescription className="max-w-3xl text-sm leading-6 text-slate-600">
                            The old React admin no longer owns this workflow. This cutover page keeps broken bookmarks and
                            stale links from dropping staff back onto the retired Node-backed experience.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6 xl:grid-cols-[1.1fr_0.9fr]">
                        <div className="space-y-4">
                            {sourcePath ? (
                                <div className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                                    <p className="text-sm font-medium text-slate-700">Original path</p>
                                    <p className="mt-1 break-all text-sm text-slate-600">{sourcePath}</p>
                                </div>
                            ) : null}

                            <div className="rounded-xl border border-slate-200 bg-white px-4 py-4">
                                <div className="flex items-start gap-3">
                                    <ShieldCheck className="mt-0.5 size-5 text-emerald-600" />
                                    <div>
                                        <p className="font-medium text-slate-950">Why this changed</p>
                                        <p className="mt-1 text-sm leading-6 text-slate-600">
                                            Admin routing is now being consolidated behind Laravel so properties, applications,
                                            leases, and operational decisions all come from one backend.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-3">
                                {notes.map((note) => (
                                    <div key={note} className="rounded-xl bg-slate-50 px-4 py-4 text-sm leading-6 text-slate-600">
                                        {note}
                                    </div>
                                ))}
                            </div>
                        </div>

                        <Card className="border-slate-200/80 bg-slate-950 text-white shadow-sm">
                            <CardHeader>
                                <div className="flex items-center gap-3">
                                    <Compass className="size-5 text-orange-300" />
                                    <CardTitle className="text-xl text-white">Suggested next stop</CardTitle>
                                </div>
                                <CardDescription className="text-slate-300">
                                    Head into the Laravel workspace that best matches this retired section.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="rounded-xl border border-white/10 bg-white/5 px-4 py-4">
                                    <p className="text-sm text-slate-300">Workspace</p>
                                    <p className="mt-1 text-lg font-semibold text-white">{suggestedWorkspace.label}</p>
                                </div>

                                <Button asChild className="w-full justify-between">
                                    <Link href={suggestedWorkspace.href}>
                                        Open workspace
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>

                                <Button asChild variant="outline" className="w-full border-white/15 bg-transparent text-white hover:bg-white/10 hover:text-white">
                                    <Link href="/dashboard">Back to dashboard</Link>
                                </Button>
                            </CardContent>
                        </Card>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
