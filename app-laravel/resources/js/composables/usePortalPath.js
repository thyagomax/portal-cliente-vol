import { usePage } from '@inertiajs/vue3';

export function usePortalPath() {
    const page = usePage();
    const basePath = page.props.app?.basePath || '';

    const withBase = (path = '') => {
        if (/^https?:\/\//.test(path)) {
            return path;
        }

        const normalizedPath = path.startsWith('/') ? path : `/${path}`;
        if (!basePath) {
            return normalizedPath;
        }

        return `${basePath}${normalizedPath}`.replace(/\/{2,}/g, '/');
    };

    return {
        basePath,
        withBase,
    };
}
