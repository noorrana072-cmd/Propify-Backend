<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

class FcmHelper {
    
    // ✅ Aapka exact JSON file ka path
    private static $serviceAccountPath = '/home/manauzlt/propify/propify-d2d34-firebase-adminsdk-fbsvc-41c55e6c45.json';
    
    private static function getAccessToken() {
        if (!file_exists(self::$serviceAccountPath)) {
            \Log::error("FCM JSON file missing at: " . self::$serviceAccountPath);
            return null;
        }

        $serviceAccount = json_decode(file_get_contents(self::$serviceAccountPath), true);
        
        $now = time();
        $header = base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        
        $payload = base64_encode(json_encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        
        $header = rtrim(strtr($header, '+/', '-_'), '=');
        $payload = rtrim(strtr($payload, '+/', '-_'), '=');
        
        $signature = '';
        openssl_sign("$header.$payload", $signature, $serviceAccount['private_key'], 'SHA256');
        $signature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
        
        $jwt = "$header.$payload.$signature";
        
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);
        
        return $response->json('access_token');
    }
    
    public static function sendNotification($fcmToken, $title, $body, $data = []) {
        if (empty($fcmToken)) return false;
        
        $serviceAccount = json_decode(file_get_contents(self::$serviceAccountPath), true);
        $projectId = $serviceAccount['project_id'];
        
        $accessToken = self::getAccessToken();
        if (!$accessToken) return false;
        
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        
        $message = [
            'message' => [
                'token' => $fcmToken,
                'notification' => [
                    'title' => $title,
                    'body'  => $body,
                ],
                'android' => [
                    'priority' => 'high',
                    'notification' => [
                        'sound' => 'default',
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    ],
                ],
                'data' => array_map('strval', $data),
            ]
        ];
        
        $response = Http::withToken($accessToken)->post($url, $message);
        return $response->successful();
    }

    /**
     * Helper to send notification using user ID directly.
     * Fetches token from DB and sends FCM.
     */
    public static function notifyUser($userId, $title, $message, $type = 'general') {
        $user = DB::table('users')->where('id', $userId)->first();
        if ($user && !empty($user->fcm_token)) {
            self::sendNotification($user->fcm_token, $title, $message, ['type' => $type]);
        }
    }
}
