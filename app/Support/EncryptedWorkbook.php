<?php

namespace App\Support;

use RuntimeException;

/**
 * Opens an Excel workbook that was saved with a password to open it (Office "Encrypt with
 * password"), returning the plain .xlsx bytes. Such a file is an OLE compound file holding
 * an EncryptionInfo stream and the encrypted package (MS-OFFCRYPTO). Both the agile
 * encryption of Excel 2010 and later and the older standard encryption are handled.
 *
 * A workbook that is not encrypted is returned unchanged.
 */
class EncryptedWorkbook
{
    private const CFB_SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private const ZIP_SIGNATURE = "PK\x03\x04";

    private const BLOCK_KEY_ENCRYPTED_KEY = "\x14\x6e\x0b\xe7\xab\xac\xd0\xd6";

    private const END_OF_CHAIN = 0xFFFFFFFE;

    public static function isEncrypted(string $bytes): bool
    {
        return str_starts_with($bytes, self::CFB_SIGNATURE);
    }

    /**
     * @throws RuntimeException when the file is not a workbook, or the password is wrong.
     */
    public static function decrypt(string $bytes, string $password): string
    {
        if (str_starts_with($bytes, self::ZIP_SIGNATURE)) {
            return $bytes;
        }
        if (! self::isEncrypted($bytes)) {
            throw new RuntimeException('This is not an Excel workbook.');
        }

        $streams = self::readCompoundFile($bytes);
        if (! isset($streams['EncryptionInfo'], $streams['EncryptedPackage'])) {
            throw new RuntimeException('This is an old Excel (.xls) file. Save it as .xlsx and upload it again.');
        }

        $info = $streams['EncryptionInfo'];
        $major = unpack('v', $info, 0)[1];
        $minor = unpack('v', $info, 2)[1];

        $plain = match (true) {
            $major === 4 && $minor === 4 => self::decryptAgile($info, $streams['EncryptedPackage'], $password),
            in_array($major, [2, 3, 4], true) && $minor === 2 => self::decryptStandard($info, $streams['EncryptedPackage'], $password),
            default => throw new RuntimeException('This workbook uses an encryption this page cannot open.'),
        };

        if (! str_starts_with($plain, self::ZIP_SIGNATURE)) {
            throw new RuntimeException('The statement password is wrong. Type the right one in the password box and upload again.');
        }

        return $plain;
    }

    /**
     * Agile encryption (version 4.4): an XML description, SHA-512 and AES in CBC mode.
     */
    private static function decryptAgile(string $info, string $package, string $password): string
    {
        $xml = @simplexml_load_string(substr($info, 8));
        if ($xml === false) {
            throw new RuntimeException('The workbook\'s encryption details cannot be read.');
        }
        $keyData = $xml->keyData;
        $encryptor = null;
        foreach ($xml->keyEncryptors->keyEncryptor as $candidate) {
            foreach ($candidate->children('http://schemas.microsoft.com/office/2006/keyEncryptor/password') as $child) {
                $encryptor = $child;
            }
        }
        if ($keyData === null || $encryptor === null) {
            throw new RuntimeException('The workbook is not protected with a password.');
        }

        $attributes = $encryptor->attributes();
        $hash = self::hashName((string) $attributes['hashAlgorithm']);
        $salt = base64_decode((string) $attributes['saltValue']);
        $spinCount = (int) $attributes['spinCount'];
        $keyBytes = intdiv((int) $attributes['keyBits'], 8);

        $digest = hash($hash, $salt.mb_convert_encoding($password, 'UTF-16LE', 'UTF-8'), true);
        for ($i = 0; $i < $spinCount; $i++) {
            $digest = hash($hash, pack('V', $i).$digest, true);
        }
        $passwordKey = self::fit(hash($hash, $digest.self::BLOCK_KEY_ENCRYPTED_KEY, true), $keyBytes);

        $secretKey = self::aesCbc(base64_decode((string) $attributes['encryptedKeyValue']), $passwordKey, $salt);

        $dataAttributes = $keyData->attributes();
        $dataHash = self::hashName((string) $dataAttributes['hashAlgorithm']);
        $dataSalt = base64_decode((string) $dataAttributes['saltValue']);
        $blockSize = (int) $dataAttributes['blockSize'];
        $secretKey = substr($secretKey, 0, intdiv((int) $dataAttributes['keyBits'], 8));

        $size = unpack('P', $package, 0)[1];
        $plain = '';
        foreach (str_split(substr($package, 8), 4096) as $segment => $chunk) {
            $iv = self::fit(hash($dataHash, $dataSalt.pack('V', $segment), true), $blockSize);
            $plain .= self::aesCbc($chunk, $secretKey, $iv);
        }

        return substr($plain, 0, $size);
    }

    /**
     * Standard encryption (version 3.2 or 4.2): SHA-1 and AES in ECB mode.
     */
    private static function decryptStandard(string $info, string $package, string $password): string
    {
        $headerSize = unpack('V', $info, 8)[1];
        $keyBits = unpack('V', $info, 12 + 16)[1];
        $verifier = substr($info, 12 + $headerSize);
        $saltSize = unpack('V', $verifier, 0)[1];
        $salt = substr($verifier, 4, $saltSize);

        $digest = sha1($salt.mb_convert_encoding($password, 'UTF-16LE', 'UTF-8'), true);
        for ($i = 0; $i < 50000; $i++) {
            $digest = sha1(pack('V', $i).$digest, true);
        }
        $final = sha1($digest.pack('V', 0), true);
        $inner = sha1(str_repeat("\x36", 64) ^ str_pad($final, 64, "\0"), true);
        $outer = sha1(str_repeat("\x5c", 64) ^ str_pad($final, 64, "\0"), true);
        $key = substr($inner.$outer, 0, intdiv($keyBits, 8));

        $size = unpack('P', $package, 0)[1];
        $body = substr($package, 8);
        $body = substr($body, 0, strlen($body) - strlen($body) % 16);
        $algorithm = 'aes-'.($keyBits).'-ecb';
        $plain = openssl_decrypt($body, $algorithm, $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);

        return substr((string) $plain, 0, $size);
    }

    private static function aesCbc(string $data, string $key, string $iv): string
    {
        $data = substr($data, 0, strlen($data) - strlen($data) % 16);
        $plain = openssl_decrypt($data, 'aes-'.(strlen($key) * 8).'-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);

        return $plain === false ? '' : $plain;
    }

    /** Cuts a hash to the length needed, or pads it with 0x36 bytes. */
    private static function fit(string $bytes, int $length): string
    {
        return strlen($bytes) >= $length ? substr($bytes, 0, $length) : str_pad($bytes, $length, "\x36");
    }

    private static function hashName(string $algorithm): string
    {
        return match (strtoupper(str_replace('-', '', $algorithm))) {
            'SHA1' => 'sha1',
            'SHA256' => 'sha256',
            'SHA384' => 'sha384',
            'SHA512' => 'sha512',
            'MD5' => 'md5',
            default => throw new RuntimeException('This workbook uses an encryption this page cannot open.'),
        };
    }

    /**
     * The top-level streams of an OLE compound file, by name.
     *
     * @return array<string, string>
     */
    private static function readCompoundFile(string $bytes): array
    {
        $sectorSize = 1 << unpack('v', $bytes, 0x1E)[1];
        $miniSectorSize = 1 << unpack('v', $bytes, 0x20)[1];
        $firstDirectorySector = unpack('V', $bytes, 0x30)[1];
        $miniStreamCutoff = unpack('V', $bytes, 0x38)[1];
        $firstMiniFatSector = unpack('V', $bytes, 0x3C)[1];
        $firstDifatSector = unpack('V', $bytes, 0x44)[1];

        $sector = fn (int $id): string => substr($bytes, ($id + 1) * $sectorSize, $sectorSize);

        $fatSectors = [];
        for ($i = 0; $i < 109; $i++) {
            $id = unpack('V', $bytes, 0x4C + $i * 4)[1];
            if ($id < self::END_OF_CHAIN - 2) {
                $fatSectors[] = $id;
            }
        }
        $perSector = intdiv($sectorSize, 4);
        $difat = $firstDifatSector;
        $guard = 0;
        while ($difat < self::END_OF_CHAIN - 2 && $guard++ < 10000) {
            $entries = array_values(unpack('V*', $sector($difat)));
            foreach (array_slice($entries, 0, $perSector - 1) as $id) {
                if ($id < self::END_OF_CHAIN - 2) {
                    $fatSectors[] = $id;
                }
            }
            $difat = $entries[$perSector - 1];
        }

        $fat = [];
        foreach ($fatSectors as $id) {
            array_push($fat, ...array_values(unpack('V*', $sector($id))));
        }

        $chain = function (int $start, array $table, callable $read) {
            $data = '';
            $seen = 0;
            for ($id = $start; $id < self::END_OF_CHAIN - 2 && isset($table[$id]) && $seen++ <= count($table); $id = $table[$id]) {
                $data .= $read($id);
            }

            return $data;
        };

        $directory = $chain($firstDirectorySector, $fat, $sector);
        $miniFat = array_values(unpack('V*', $chain($firstMiniFatSector, $fat, $sector)) ?: []);

        $entries = [];
        foreach (str_split($directory, 128) as $entry) {
            if (strlen($entry) < 128) {
                continue;
            }
            $nameLength = unpack('v', $entry, 64)[1];
            $entries[] = [
                'name' => mb_convert_encoding(substr($entry, 0, max(0, $nameLength - 2)), 'UTF-8', 'UTF-16LE'),
                'type' => ord($entry[66]),
                'start' => unpack('V', $entry, 116)[1],
                'size' => unpack('V', $entry, 120)[1],
            ];
        }

        $root = collect($entries)->firstWhere('type', 5);
        $miniStream = $root ? $chain($root['start'], $fat, $sector) : '';
        $miniSector = fn (int $id): string => substr($miniStream, $id * $miniSectorSize, $miniSectorSize);

        $streams = [];
        foreach ($entries as $entry) {
            if ($entry['type'] !== 2) {
                continue;
            }
            $data = $entry['size'] < $miniStreamCutoff
                ? $chain($entry['start'], $miniFat, $miniSector)
                : $chain($entry['start'], $fat, $sector);
            $streams[$entry['name']] = substr($data, 0, $entry['size']);
        }

        return $streams;
    }
}
