// Taille d'un fichier en français (Q47 §7) : « 512 o », « 220 Ko », « 1,2 Mo ».
// Nulle quand la taille est inconnue.
const megabytes = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

export function formatFileSize(bytes: number | null): string | null {
    if (bytes === null) {
        return null;
    }

    if (bytes < 1024) {
        return `${bytes} o`;
    }

    if (bytes < 1_048_576) {
        return `${Math.max(1, Math.round(bytes / 1024))} Ko`;
    }

    return `${megabytes.format(bytes / 1_048_576)} Mo`;
}

// Fichier joint à une réponse (Q48 §2, §10) : le composeur refuse dès la sélection ;
// le serveur revérifie. 1 Mo = 1 048 576 octets, comme côté serveur.
export function attachmentSizeError(
    size: number,
    maxSizeMb: number,
): string | null {
    return size > maxSizeMb * 1_048_576
        ? `Le fichier dépasse ${maxSizeMb} Mo.`
        : null;
}

export function attachmentLimitLabel(maxSizeMb: number): string {
    return `${maxSizeMb} Mo maximum`;
}
