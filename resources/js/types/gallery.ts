export interface GalleryItem {
    id: number;
    type: 'photo' | 'video';
    name: string;
    width: number | null;
    height: number | null;
    thumb_url: string | null;
    view_url: string;
    download_url: string;
}

export interface GallerySection {
    id: number | null;
    title: string | null;
    items: GalleryItem[];
}

/** Event dates have no time, so read them as local dates to avoid showing the day before. */
export const formatEventDate = (date: string) =>
    new Date(`${date.slice(0, 10)}T00:00:00`).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });

export const countLabel = (count: number, noun: string) => `${count} ${noun}${count === 1 ? '' : 's'}`;
