import { History } from 'lucide-react';
import { ActivityHistoryList } from '@/components/app/activity-history-list';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';
import type { ActivityHistoryItem } from '@/types';

type Props = {
    items: ActivityHistoryItem[];
    title?: string;
    description?: string;
    emptyMessage?: string;
    className?: string;
};

export function ActivityHistoryCard({
    items,
    title = 'Riwayat Aktivitas',
    description = 'Catatan internal siapa yang membuat dan mengubah data ini.',
    emptyMessage = 'Belum ada riwayat aktivitas.',
    className,
}: Props) {
    return (
        <Card className={cn('min-w-0', className)}>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <History
                        className="size-4 text-primary"
                        aria-hidden="true"
                    />
                    {title}
                </CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>
            <CardContent>
                <ActivityHistoryList
                    items={items}
                    emptyMessage={emptyMessage}
                />
            </CardContent>
        </Card>
    );
}
