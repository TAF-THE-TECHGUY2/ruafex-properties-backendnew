import { Head, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type WebsiteSettings = {
    homepageHeading: string;
    homepageSubheading: string;
    contactEmail: string;
    phoneNumber: string;
    address: string;
    facebookUrl: string;
    instagramUrl: string;
    linkedinUrl: string;
    xUrl: string;
    youtubeUrl: string;
};

export default function WebsiteSettingsPage({
    settings,
}: {
    settings: WebsiteSettings;
}) {
    const form = useForm({
        homepageHeading: settings.homepageHeading,
        homepageSubheading: settings.homepageSubheading,
        contactEmail: settings.contactEmail,
        phoneNumber: settings.phoneNumber,
        address: settings.address,
        facebookUrl: settings.facebookUrl,
        instagramUrl: settings.instagramUrl,
        linkedinUrl: settings.linkedinUrl,
        xUrl: settings.xUrl,
        youtubeUrl: settings.youtubeUrl,
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = () => {
        form.transform((data) => ({
            homepage_heading: data.homepageHeading || null,
            homepage_subheading: data.homepageSubheading || null,
            contact_email: data.contactEmail || null,
            phone_number: data.phoneNumber || null,
            address: data.address || null,
            facebook_url: data.facebookUrl || null,
            instagram_url: data.instagramUrl || null,
            linkedin_url: data.linkedinUrl || null,
            x_url: data.xUrl || null,
            youtube_url: data.youtubeUrl || null,
        }));

        form.patch('/settings/website', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Website settings" />

            <div className="space-y-6">
                <Heading
                    title="Website settings"
                    description="Manage homepage messaging and the public contact details the React website can read from Laravel."
                    variant="small"
                />

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="homepage-heading">Homepage heading</Label>
                        <Input
                            id="homepage-heading"
                            value={form.data.homepageHeading}
                            onChange={(event) => form.setData('homepageHeading', event.target.value)}
                        />
                        {errors.homepage_heading ? <p className="text-sm text-rose-600">{errors.homepage_heading}</p> : null}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="homepage-subheading">Homepage subheading</Label>
                        <textarea
                            id="homepage-subheading"
                            value={form.data.homepageSubheading}
                            onChange={(event) => form.setData('homepageSubheading', event.target.value)}
                            className="min-h-32 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                        />
                        {errors.homepage_subheading ? <p className="text-sm text-rose-600">{errors.homepage_subheading}</p> : null}
                    </div>

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="contact-email">Contact email</Label>
                            <Input
                                id="contact-email"
                                value={form.data.contactEmail}
                                onChange={(event) => form.setData('contactEmail', event.target.value)}
                            />
                            {errors.contact_email ? <p className="text-sm text-rose-600">{errors.contact_email}</p> : null}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="phone-number">Phone number</Label>
                            <Input
                                id="phone-number"
                                value={form.data.phoneNumber}
                                onChange={(event) => form.setData('phoneNumber', event.target.value)}
                            />
                            {errors.phone_number ? <p className="text-sm text-rose-600">{errors.phone_number}</p> : null}
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="address">Address</Label>
                        <textarea
                            id="address"
                            value={form.data.address}
                            onChange={(event) => form.setData('address', event.target.value)}
                            className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                        />
                        {form.errors.address ? <p className="text-sm text-rose-600">{form.errors.address}</p> : null}
                    </div>

                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="facebook-url">Facebook URL</Label>
                            <Input id="facebook-url" value={form.data.facebookUrl} onChange={(event) => form.setData('facebookUrl', event.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="instagram-url">Instagram URL</Label>
                            <Input id="instagram-url" value={form.data.instagramUrl} onChange={(event) => form.setData('instagramUrl', event.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="linkedin-url">LinkedIn URL</Label>
                            <Input id="linkedin-url" value={form.data.linkedinUrl} onChange={(event) => form.setData('linkedinUrl', event.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="x-url">X URL</Label>
                            <Input id="x-url" value={form.data.xUrl} onChange={(event) => form.setData('xUrl', event.target.value)} />
                        </div>
                        <div className="grid gap-2 md:col-span-2">
                            <Label htmlFor="youtube-url">YouTube URL</Label>
                            <Input id="youtube-url" value={form.data.youtubeUrl} onChange={(event) => form.setData('youtubeUrl', event.target.value)} />
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <Button type="button" onClick={submit} disabled={form.processing}>
                            Save website settings
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}

WebsiteSettingsPage.layout = {
    breadcrumbs: [
        {
            title: 'Website settings',
            href: '/settings/website',
        },
    ],
};
