<?php
// includes/levenshtein_helper.php

/**
 * Menghitung persentase kemiripan (Similarity) berdasarkan nilai Levenshtein Distance.
 * Rumus: (1 - (Distance / Max_Length)) * 100
 */
function get_similarity_percentage(string $word1, string $word2, int $distance): float {
    $maxLen = max(mb_strlen($word1), mb_strlen($word2));
    if ($maxLen === 0) return 100.0;
    return round((1 - ($distance / $maxLen)) * 100, 2);
}

/**
 * Memproses teks OCR mentah, memecahnya menjadi token (kata), mencocokkannya
 * dengan kamus database, dan mencatat matriks perubahan.
 */
function process_levenshtein_correction(PDO $pdo, string $rawText): array {
    $threshold = (int)get_setting('levenshtein_threshold', '3');
    
    // Ambil data kamus master
    $stmt = $pdo->query("SELECT word FROM master_dictionary");
    $dictionary = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Fallback jika kamus kosong
    if (empty($dictionary)) {
        return [
            'raw_text' => $rawText,
            'corrected_text' => $rawText,
            'total_words' => str_word_count($rawText),
            'corrected_words_count' => 0,
            'avg_distance' => 0,
            'avg_similarity' => 100,
            'matrix_details' => []
        ];
    }

    // Tokenisasi: Pisahkan teks berdasarkan spasi dan tanda baca, tapi pertahankan delimiternya
    $tokens = preg_split('/(\b|\s+|[.,;!?:\n\r]+)/u', $rawText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    
    $correctedText = '';
    $matrixDetails = [];
    $totalDistance = 0;
    $totalSimilarity = 0;
    $wordsProcessed = 0;
    $correctedCount = 0;

    $dictLookup = [];
    $dictEntries = [];
    foreach ($dictionary as $w) {
        $lower = strtolower($w);
        $dictLookup[$lower] = true;
        $dictEntries[] = ['word' => $lower, 'len' => strlen($lower)];
    }

    foreach ($tokens as $token) {
        $tokenLen = strlen($token);
        if (!preg_match('/^[a-zA-Z]+$/', $token) || $tokenLen < 4) {
            $correctedText .= $token;
            continue;
        }

        $tokenLower = strtolower($token);
        if (isset($dictLookup[$tokenLower])) {
            $wordsProcessed++;
            $totalSimilarity += 100;
            $correctedText .= $token;
            continue;
        }

        $effectiveThreshold = min($threshold, max(1, (int)floor(($tokenLen + 1) * 0.2)));
        $bestMatch = $token;
        $minDistance = -1;

        foreach ($dictEntries as $entry) {
            if ($entry['len'] < 5 || abs($tokenLen - $entry['len']) > $effectiveThreshold) {
                continue;
            }

            $distance = levenshtein($tokenLower, $entry['word']);
            if ($distance <= $effectiveThreshold && ($minDistance === -1 || $distance < $minDistance)) {
                $minDistance = $distance;
                $bestMatch = ctype_upper(substr($token, 0, 1)) ? ucfirst($entry['word']) : $entry['word'];
            }
        }

        $similarity = ($minDistance !== -1) ? get_similarity_percentage($token, $bestMatch, $minDistance) : 0;
        $sameInitial = strtolower(substr($token, 0, 1)) === strtolower(substr($bestMatch, 0, 1));

        if ($minDistance > 0 && $similarity >= 80.0 && ($sameInitial || $similarity >= 88.0)) {
            $correctedCount++;
            $matrixDetails[] = [
                'original' => $token,
                'corrected' => $bestMatch,
                'distance' => $minDistance,
                'similarity' => $similarity
            ];
            $totalDistance += $minDistance;
            $totalSimilarity += $similarity;
            $wordsProcessed++;
            $correctedText .= $bestMatch;
        } else {
            $correctedText .= $token;
        }
    }

    $avgDistance = $correctedCount > 0 ? round($totalDistance / $correctedCount, 2) : 0;
    $avgSimilarity = $wordsProcessed > 0 ? round($totalSimilarity / $wordsProcessed, 2) : 100;

    return [
        'raw_text' => $rawText,
        'corrected_text' => $correctedText,
        'total_words' => str_word_count($rawText),
        'corrected_words_count' => $correctedCount,
        'avg_distance' => $avgDistance,
        'avg_similarity' => $avgSimilarity,
        'matrix_details' => $matrixDetails
    ];
}