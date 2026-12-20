import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Eye, Info } from 'lucide-react';
import { FormRenderer } from '@/components/form-renderer/form-renderer';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { AdminFormPreviewProps } from '@/types';

export default function AdminFormPreview({
    form,
    version,
    assets,
}: AdminFormPreviewProps) {
    return (
        <>
            <Head title={`Preview — ${form.name}`} />

            <div className="space-y-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="truncate text-xl font-semibold tracking-tight text-foreground sm:text-2xl">
                                Preview: {form.name}
                            </h1>
                            <Badge variant="outline">
                                Draft v{version.version_no}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Tampilan form sesuai draft tersimpan. Kembali ke
                            builder untuk mengubah schema.
                        </p>
                    </div>

                    <Button asChild variant="outline" size="sm">
                        <Link href={`/admin/forms/${form.id}/builder`}>
                            <ArrowLeft aria-hidden="true" />
                            Kembali ke Builder
                        </Link>
                    </Button>
                </div>

                <Alert className="border-primary/30 bg-primary/5">
                    <Eye aria-hidden="true" />
                    <AlertTitle>Mode Preview — data tidak disimpan</AlertTitle>
                    <AlertDescription>
                        <span className="flex flex-wrap items-center gap-1.5">
                            <Info className="size-3.5" aria-hidden="true" />
                            Preview memakai draft tersimpan; tidak membuat draft
                            atau submission, tidak mengirim email, dan upload
                            file dinonaktifkan.
                        </span>
                    </AlertDescription>
                </Alert>

                <div className="overflow-hidden rounded-xl border border-border shadow-xs">
                    <FormRenderer
                        schema={version.schema}
                        mode="preview"
                        assets={assets}
                    />
                </div>
            </div>
        </>
    );
}

AdminFormPreview.layout = {
    breadcrumbs: [
        {
            title: 'Kelola Form',
            href: '/admin/forms',
        },
        {
            title: 'Preview',
            href: '/admin/forms',
        },
    ],
};
