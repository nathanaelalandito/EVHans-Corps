const NUMBER_PATTERN = /^Port\s+(\d+)$/i;
const LETTER_PATTERN = /^Port\s+([A-Za-z]+)$/i;

/** Mengubah urutan huruf (A, B, ..., Z, AA) menjadi nilai numerik. */
function letterValue(letters) {
    return [...letters].reduce((value, letter) => value * 26 + (letter.charCodeAt(0) - 64), 0);
}

/** Mengubah nilai numerik menjadi urutan huruf (A, B, ..., Z, AA). */
function letterFromValue(value) {
    let letters = '';
    let remaining = value;

    while (remaining > 0) {
        letters = String.fromCharCode(65 + ((remaining - 1) % 26)) + letters;
        remaining = Math.floor((remaining - 1) / 26);
    }

    return letters;
}

/**
 * Menentukan nomor port berikutnya sesuai pola penamaan yang sudah dipakai:
 * "Port A" berlanjut menjadi "Port B", sedangkan "Port 1" berlanjut menjadi "Port 2".
 */
export function nextPortNumber(ports) {
    const orderedPorts = [...(ports || [])].sort((left, right) => Number(left.id_port) - Number(right.id_port));
    let scheme = 'number';
    let maxNumber = 0;
    let maxLetter = '';

    orderedPorts.forEach((port) => {
        const value = String(port.nomor_port || '').trim();
        const numberMatch = NUMBER_PATTERN.exec(value);

        if (numberMatch) {
            scheme = 'number';
            maxNumber = Math.max(maxNumber, Number(numberMatch[1]));

            return;
        }

        const letterMatch = LETTER_PATTERN.exec(value);

        if (letterMatch) {
            scheme = 'letter';
            const letter = letterMatch[1].toUpperCase();
            if (letterValue(letter) > letterValue(maxLetter)) maxLetter = letter;
        }
    });

    if (scheme === 'letter') {
        return `Port ${letterFromValue(letterValue(maxLetter) + 1)}`;
    }

    return `Port ${maxNumber + 1}`;
}
