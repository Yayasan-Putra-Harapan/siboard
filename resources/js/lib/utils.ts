import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export const NAMA_APLIKASI: string = import.meta.env.VITE_APP_NAME ?? 'SIBoard';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}
