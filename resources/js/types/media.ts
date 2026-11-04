/** A library image as the website renders it (`App\Models\Asset::toImage()`). */
export interface SiteImageData {
    id: number;
    url: string;
    srcset: string | null;
    /** Small thumbnail shown blurred while the photo loads. */
    placeholder: string | null;
    width: number;
    height: number;
    alt: string;
    focal: { x: number; y: number };
}

/** A library image in the admin (`App\Models\Asset::toLibraryItem()`). */
export interface LibraryAsset extends SiteImageData {
    title: string | null;
    thumb: string;
    usageCount: number;
    createdAt: string;
}
