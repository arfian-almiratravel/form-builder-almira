import { Facebook, Instagram, Linkedin, Youtube } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { SocialLink, SocialPlatform } from '@/types';

function TikTokIcon({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="currentColor"
            aria-hidden="true"
            className={className}
        >
            <path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z" />
        </svg>
    );
}

export function SocialPlatformIcon({
    platform,
    className,
}: {
    platform: SocialPlatform;
    className?: string;
}) {
    switch (platform) {
        case 'instagram':
            return <Instagram className={className} aria-hidden="true" />;
        case 'tiktok':
            return <TikTokIcon className={className} />;
        case 'facebook':
            return <Facebook className={className} aria-hidden="true" />;
        case 'youtube':
            return <Youtube className={className} aria-hidden="true" />;
        case 'linkedin':
            return <Linkedin className={className} aria-hidden="true" />;
    }
}

type SocialLinksProps = {
    links: SocialLink[];
    variant?: 'footer' | 'success';
    className?: string;
};

export function SocialLinks({
    links,
    variant = 'footer',
    className,
}: SocialLinksProps) {
    if (links.length === 0) {
        return null;
    }

    const isSuccess = variant === 'success';

    return (
        <ul
            className={cn(
                'flex flex-wrap items-center gap-2',
                isSuccess && 'justify-center',
                className,
            )}
            aria-label="Sosial media Almira Travel"
        >
            {links.map((link) => (
                <li key={link.platform}>
                    <a
                        href={link.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={`${link.label} Almira Travel`}
                        title={link.label}
                        className={cn(
                            'inline-flex size-9 items-center justify-center rounded-full border transition-colors outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
                            isSuccess
                                ? 'border text-current hover:opacity-80 focus-visible:ring-[var(--form-primary)] focus-visible:ring-offset-[var(--form-surface)]'
                                : 'border-border bg-background text-foreground hover:bg-primary hover:text-primary-foreground focus-visible:ring-ring focus-visible:ring-offset-background',
                        )}
                        style={
                            isSuccess
                                ? {
                                      borderColor:
                                          'color-mix(in srgb, currentColor 25%, transparent)',
                                  }
                                : undefined
                        }
                    >
                        <SocialPlatformIcon
                            platform={link.platform}
                            className="size-4"
                        />
                    </a>
                </li>
            ))}
        </ul>
    );
}
