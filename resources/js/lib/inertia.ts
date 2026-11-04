const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/** Marketing pages provide their full SEO title, which already names the brand. */
export function resolveTitle(title: string): string {
    return title.includes(appName) ? title : `${title} - ${appName}`;
}
