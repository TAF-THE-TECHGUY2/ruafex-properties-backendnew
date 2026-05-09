import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

export default function Register() {
    return (
        <>
            <Head title="Registration disabled" />

            <div className="space-y-6 text-center">
                <p className="text-sm leading-6 text-muted-foreground">
                    Self-service registration is disabled for this admin. Ask an
                    administrator to create your account if you need access.
                </p>

                <div className="text-sm text-muted-foreground">
                    Already have an account?{' '}
                    <TextLink href={login()}>Log in</TextLink>
                </div>
            </div>
        </>
    );
}

Register.layout = {
    title: 'Registration disabled',
    description: 'Account creation is managed internally for this admin.',
};
