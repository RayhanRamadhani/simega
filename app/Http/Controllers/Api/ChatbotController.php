<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\ChatHistory;
use Carbon\Carbon;
use Throwable;

class ChatbotController extends BaseController
{
    /**
     * Mengirim pesan dan mendapatkan respons dari chatbot
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function chat(Request $request)
    {
        try {
            $user = $request->user();
            
            // Validasi input
            $validator = \Validator::make($request->all(), [
                'content' => 'required|string|max:1000'
            ]);
            
            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', $validator->errors(), 422);
            }
            
            // Cek limit chat user
            if ($user->tier !== 'PRO' && $user->ischatting <= 0) {
                return $this->errorResponse('Chat limit reached', [
                    'error_code' => 'chat_limit_reached',
                    'remaining_chats' => 0
                ], 403);
            }
            
            // Ambil riwayat chat (2 percakapan terakhir, konsisten dengan web)
            $chatHistory = ChatHistory::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->take(2)
                ->get()
                ->reverse()
                ->values();
            
            // GEMINI API
            $apiKey = config('services.gemini.key');
            if (empty($apiKey)) {
                return $this->errorResponse('API configuration error', [], 500);
            }

            // Kurangi jumlah chat yang tersedia (kecuali user PRO)
            if ($user->tier !== 'PRO') {
                $user->ischatting -= 1;
                $user->save();
            }
            
            // Format riwayat chat untuk Gemini
            $formattedHistory = [];
            foreach ($chatHistory as $chat) {
                $formattedHistory[] = [
                    "role" => "user",
                    "parts" => [["text" => $chat->user_message]]
                ];
                $formattedHistory[] = [
                    "role" => "model",
                    "parts" => [["text" => $chat->bot_response]]
                ];
            }
            
            // Konstruksi payload untuk Gemini API
            $payload = [
                "contents" => [],
                "generationConfig" => [
                    "temperature" => 0.9,
                    "maxOutputTokens" => 800,
                    "topP" => 0.95,
                ],
                "safetySettings" => [
                    [
                        "category" => "HARM_CATEGORY_DANGEROUS_CONTENT",
                        "threshold" => "BLOCK_NONE"
                    ]
                ]
            ];

            // Set initial contents based on history
            if (count($formattedHistory) > 0) {
                $payload["contents"] = $formattedHistory;
            } else {
                $payload["contents"] = [
                    [
                        "role" => "model",
                        "parts" => [["text" => "Hai! Aku Roki, project manager yang bisa membantu kamu merancang tugas. Ada yang bisa kubantu?"]]
                    ]
                ];
            }
            
            // Add user message
            $originalUserMessage = $request->content;
            $apiUserMessage = $originalUserMessage . " (Tolong jawab singkat dan padat tidak lebih dari 300 kata, tanyakan kebutuhanya dulu jika perlu)";
            
            $payload["contents"][] = [
                "role" => "user",
                "parts" => [["text" => $apiUserMessage]]
            ];
            
            // Log request
            \Log::info('Gemini API request', [
                'user_id' => $user->id,
                'history_count' => count($formattedHistory),
                'message_length' => strlen($originalUserMessage)
            ]);
            
            // Send request to Gemini API
            $response = Http::withHeaders([
                "Content-Type" => "application/json",
                "x-goog-api-key" => $apiKey
            ])->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent', $payload);
            
            $responseData = $response->json();

            if (isset($responseData['error'])) {
                return $this->errorResponse('Gemini API error', [
                    'api_message' => $responseData['error']['message'] ?? 'Unknown error'
                ], 500);
            }

            $botResponse = "";
            if (isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
                $botResponse = $responseData['candidates'][0]['content']['parts'][0]['text'];
                
                // Clean up response if needed
                if (strlen($botResponse) >= 7800 || !preg_match('/[.!?]$/', trim($botResponse))) {
                    $botResponse .= "\n\n*(Respons dipotong karena terlalu panjang)*";
                }

                if (substr_count($botResponse, "```") % 2 !== 0) {
                    $botResponse .= "\n```";
                }
                
                // Save conversation to database
                ChatHistory::create([
                    'user_id' => $user->id,
                    'user_message' => $originalUserMessage,
                    'bot_response' => $botResponse,
                ]);
                
                return $this->successResponse('Chat response generated successfully', [
                    'response' => $botResponse,
                    'remaining_chats' => $user->tier === 'PRO' ? 'unlimited' : $user->ischatting,
                    'timestamp' => Carbon::now()->toIso8601String()
                ]);
            }
            
            return $this->errorResponse('Incomplete response from Gemini API', [], 500);
            
        } catch (Throwable $e) {
            \Log::error('Chatbot error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            return $this->errorResponse('An error occurred', [
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mendapatkan riwayat chat pengguna
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getHistory(Request $request)
    {
        try {
            $user = $request->user();
            
            // Default limit 10, tapi bisa diubah via query parameter
            $limit = $request->query('limit', 10);
            
            // Validasi limit (1-50)
            $limit = max(1, min(50, (int) $limit));
            
            $chatHistory = ChatHistory::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->take($limit)
                ->get()
                ->map(function($chat) {
                    return [
                        'id' => $chat->id,
                        'user_message' => $chat->user_message,
                        'bot_response' => $chat->bot_response,
                        'created_at' => $chat->created_at->toIso8601String()
                    ];
                });
            
            return $this->successResponse('Chat history retrieved successfully', [
                'history' => $chatHistory,
                'has_chat_quota' => ($user->tier === 'PRO' || $user->ischatting > 0),
                'remaining_chats' => $user->tier === 'PRO' ? 'unlimited' : $user->ischatting
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse('Failed to retrieve chat history', [
                'message' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Menghapus riwayat chat
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function clearHistory(Request $request)
    {
        try {
            $user = $request->user();
            
            // Hapus semua riwayat chat milik user
            $deleted = ChatHistory::where('user_id', $user->id)->delete();
            
            return $this->successResponse('Chat history cleared successfully', [
                'deleted_count' => $deleted
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse('Failed to clear chat history', [
                'message' => $e->getMessage()
            ], 500);
        }
    }
}