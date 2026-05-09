import { Head, Link, router, useForm } from '@inertiajs/react';
import { Search, Settings2, Trash2, UserPlus } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type RoleOption = {
    value: string;
    label: string;
};

type UserRecord = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    status: string;
    role: string | null;
    roleLabel: string;
    createdAt: string | null;
    updatedAt: string | null;
    isSelf: boolean;
    canDelete: boolean;
    canDisable: boolean;
};

type Drafts = Record<number, {
    name: string;
    email: string;
    phone: string;
    role: string;
    status: string;
    password: string;
}>;

function statusBadgeClass(status: string): string {
    return status === 'active'
        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
        : 'border-slate-300 bg-slate-100 text-slate-700';
}

export default function UsersIndex({
    filters,
    roleOptions,
    summary,
    users,
}: {
    filters: {
        search: string;
        role: string | null;
        status: string | null;
    };
    roleOptions: RoleOption[];
    summary: {
        all: number;
        active: number;
        disabled: number;
    };
    users: UserRecord[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [role, setRole] = useState(filters.role ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [drafts, setDrafts] = useState<Drafts>({});
    const [savingId, setSavingId] = useState<number | null>(null);
    const createForm = useForm({
        name: '',
        email: '',
        phone: '',
        role: roleOptions[0]?.value ?? 'agent',
        status: 'active',
        password: '',
    });

    useEffect(() => {
        const nextDrafts: Drafts = {};

        for (const user of users) {
            nextDrafts[user.id] = {
                name: user.name,
                email: user.email,
                phone: user.phone ?? '',
                role: user.role ?? '',
                status: user.status,
                password: '',
            };
        }

        setDrafts(nextDrafts);
    }, [users]);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            '/settings/users',
            {
                search: search || undefined,
                role: role || undefined,
                status: status || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const clearFilters = () => {
        setSearch('');
        setRole('');
        setStatus('');
        router.get('/settings/users', {}, { preserveState: true, replace: true });
    };

    const createUser = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        createForm.post('/settings/users', {
            preserveScroll: true,
            onSuccess: () =>
                createForm.reset('name', 'email', 'phone', 'password'),
        });
    };

    const updateDraft = (userId: number, field: keyof Drafts[number], value: string) => {
        setDrafts((current) => ({
            ...current,
            [userId]: {
                ...current[userId],
                [field]: value,
            },
        }));
    };

    const saveUser = (userId: number) => {
        const draft = drafts[userId];

        if (!draft) {
            return;
        }

        setSavingId(userId);

        router.patch(
            `/settings/users/${userId}`,
            {
                name: draft.name,
                email: draft.email,
                phone: draft.phone || null,
                role: draft.role,
                status: draft.status,
                password: draft.password || null,
            },
            {
                preserveScroll: true,
                onFinish: () => setSavingId(null),
            },
        );
    };

    const deleteUser = (user: UserRecord) => {
        if (!window.confirm(`Delete ${user.email}?`)) {
            return;
        }

        router.delete(`/settings/users/${user.id}`, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Users" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Total users</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.all}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Active</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.active}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader className="gap-1">
                            <CardDescription>Disabled</CardDescription>
                            <CardTitle className="text-3xl text-slate-950">{summary.disabled}</CardTitle>
                        </CardHeader>
                    </Card>
                </section>

                <div className="grid gap-6 xl:grid-cols-[0.9fr_1.1fr]">
                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader>
                            <div className="flex items-center gap-3">
                                <UserPlus className="size-5 text-slate-500" />
                                <div>
                                    <CardTitle className="text-xl text-slate-950">Create user</CardTitle>
                                    <CardDescription className="text-slate-600">
                                        Add a new admin or staff account directly in Laravel.
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={createUser} className="space-y-4">
                                <div className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Name</span>
                                    <Input value={createForm.data.name} onChange={(event) => createForm.setData('name', event.target.value)} />
                                    {createForm.errors.name ? <p className="text-sm text-rose-600">{createForm.errors.name}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Email</span>
                                    <Input value={createForm.data.email} onChange={(event) => createForm.setData('email', event.target.value)} />
                                    {createForm.errors.email ? <p className="text-sm text-rose-600">{createForm.errors.email}</p> : null}
                                </div>

                                <div className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Phone</span>
                                    <Input value={createForm.data.phone} onChange={(event) => createForm.setData('phone', event.target.value)} />
                                </div>

                                <div className="grid gap-4 md:grid-cols-2">
                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">Role</span>
                                        <select
                                            value={createForm.data.role}
                                            onChange={(event) => createForm.setData('role', event.target.value)}
                                            className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        >
                                            {roleOptions.map((option) => (
                                                <option key={option.value} value={option.value}>
                                                    {option.label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>

                                    <label className="grid gap-2">
                                        <span className="text-sm font-medium text-slate-700">Status</span>
                                        <select
                                            value={createForm.data.status}
                                            onChange={(event) => createForm.setData('status', event.target.value)}
                                            className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                        >
                                            <option value="active">Active</option>
                                            <option value="disabled">Disabled</option>
                                        </select>
                                    </label>
                                </div>

                                <div className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Password</span>
                                    <Input type="password" value={createForm.data.password} onChange={(event) => createForm.setData('password', event.target.value)} />
                                    {createForm.errors.password ? <p className="text-sm text-rose-600">{createForm.errors.password}</p> : null}
                                </div>

                                <Button type="submit" disabled={createForm.processing}>
                                    Create user
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="border-slate-200/80 shadow-sm">
                        <CardHeader>
                            <CardTitle className="text-xl text-slate-950">Users</CardTitle>
                            <CardDescription className="text-slate-600">
                                Search, filter, adjust roles, disable accounts, or remove old access without dropping back to the retired Node admin.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <form onSubmit={applyFilters} className="grid gap-3 lg:grid-cols-[1.2fr_0.8fr_0.8fr_auto_auto]">
                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Search</span>
                                    <div className="relative">
                                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                                        <Input
                                            value={search}
                                            onChange={(event) => setSearch(event.target.value)}
                                            className="pl-9"
                                            placeholder="Name, email, or phone"
                                        />
                                    </div>
                                </label>

                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Role</span>
                                    <select
                                        value={role}
                                        onChange={(event) => setRole(event.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                    >
                                        <option value="">All roles</option>
                                        {roleOptions.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label className="grid gap-2">
                                    <span className="text-sm font-medium text-slate-700">Status</span>
                                    <select
                                        value={status}
                                        onChange={(event) => setStatus(event.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                    >
                                        <option value="">All statuses</option>
                                        <option value="active">Active</option>
                                        <option value="disabled">Disabled</option>
                                    </select>
                                </label>

                                <div className="flex items-end">
                                    <Button type="submit" className="w-full lg:w-auto">
                                        <Settings2 className="size-4" />
                                        Apply filters
                                    </Button>
                                </div>

                                <div className="flex items-end">
                                    <Button type="button" variant="outline" className="w-full lg:w-auto" onClick={clearFilters}>
                                        Clear
                                    </Button>
                                </div>
                            </form>

                            <div className="space-y-4">
                                {users.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center text-sm text-slate-600">
                                        No users matched the current filters.
                                    </div>
                                ) : (
                                    users.map((user) => {
                                        const draft = drafts[user.id];

                                        if (!draft) {
                                            return null;
                                        }

                                        return (
                                            <Card key={user.id} className="border-slate-200 shadow-none">
                                                <CardContent className="space-y-4 p-5">
                                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                                        <div className="space-y-2">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <p className="text-lg font-semibold text-slate-950">{user.name}</p>
                                                                <Badge variant="outline" className={statusBadgeClass(user.status)}>
                                                                    {user.status}
                                                                </Badge>
                                                                <Badge variant="outline" className="border-slate-200 bg-white text-slate-700">
                                                                    {user.roleLabel}
                                                                </Badge>
                                                                {user.isSelf ? (
                                                                    <Badge variant="outline" className="border-blue-200 bg-blue-50 text-blue-800">
                                                                        You
                                                                    </Badge>
                                                                ) : null}
                                                            </div>
                                                            <p className="text-sm text-slate-600">{user.email}</p>
                                                            <p className="text-sm text-slate-500">
                                                                Created {user.createdAt ?? 'unknown'} · Updated {user.updatedAt ?? 'unknown'}
                                                            </p>
                                                        </div>
                                                        {!user.isSelf ? (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                className="text-rose-700 hover:text-rose-700"
                                                                onClick={() => deleteUser(user)}
                                                            >
                                                                <Trash2 className="size-4" />
                                                                Delete
                                                            </Button>
                                                        ) : (
                                                            <Button variant="outline" asChild>
                                                                <Link href="/settings/profile">Open your profile</Link>
                                                            </Button>
                                                        )}
                                                    </div>

                                                    <div className="grid gap-4 md:grid-cols-2">
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Name</span>
                                                            <Input value={draft.name} onChange={(event) => updateDraft(user.id, 'name', event.target.value)} />
                                                        </label>
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Email</span>
                                                            <Input value={draft.email} onChange={(event) => updateDraft(user.id, 'email', event.target.value)} />
                                                        </label>
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Phone</span>
                                                            <Input value={draft.phone} onChange={(event) => updateDraft(user.id, 'phone', event.target.value)} />
                                                        </label>
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Role</span>
                                                            <select
                                                                value={draft.role}
                                                                onChange={(event) => updateDraft(user.id, 'role', event.target.value)}
                                                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                                            >
                                                                {roleOptions.map((option) => (
                                                                    <option key={option.value} value={option.value}>
                                                                        {option.label}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        </label>
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Status</span>
                                                            <select
                                                                value={draft.status}
                                                                onChange={(event) => updateDraft(user.id, 'status', event.target.value)}
                                                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                                                            >
                                                                <option value="active">Active</option>
                                                                <option value="disabled">Disabled</option>
                                                            </select>
                                                        </label>
                                                        <label className="grid gap-2">
                                                            <span className="text-sm font-medium text-slate-700">Reset password</span>
                                                            <Input
                                                                type="password"
                                                                value={draft.password}
                                                                onChange={(event) => updateDraft(user.id, 'password', event.target.value)}
                                                                placeholder="Leave blank to keep current password"
                                                            />
                                                        </label>
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-4">
                                                        <Button type="button" onClick={() => saveUser(user.id)} disabled={savingId === user.id}>
                                                            Save changes
                                                        </Button>
                                                        {user.isSelf ? (
                                                            <p className="text-sm text-slate-500">
                                                                Your own account cannot be disabled or deleted here.
                                                            </p>
                                                        ) : null}
                                                    </div>
                                                </CardContent>
                                            </Card>
                                        );
                                    })
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
