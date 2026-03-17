<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Models\Task;
use Illuminate\Http\Request;
use Carbon\Carbon;

class TaskController extends BaseController
{
    /**
     * Tampilkan daftar task pengguna dengan filter dan pagination
     */
    public function index(Request $request)
    {
        // Hanya tampilkan task milik user yang login
        $query = Task::query()->where('userid', $request->user()->id);
        
        // Filter berdasarkan status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }
        
        // Filter berdasarkan prioritas
        if ($request->has('priority')) {
            $query->where('ispriority', $request->boolean('priority'));
        }
        
        // Filter berdasarkan deadline
        if ($request->has('deadline_from')) {
            $query->where('deadline', '>=', $request->deadline_from);
        }
        
        if ($request->has('deadline_to')) {
            $query->where('deadline', '<=', $request->deadline_to);
        }
        
        // Pagination
        $perPage = $request->get('per_page', 10);
        $tasks = $query->latest()->paginate($perPage);
        
        return $this->successResponse('Tasks retrieved successfully', $tasks);
    }

    /**
     * Simpan task baru dengan validasi tier pengguna
     */
    public function store(Request $request)
    {
        $user = $request->user();
        
        // Pastikan email sudah diverifikasi
        if ($user->email_verified_at === null) {
            return $this->errorResponse('Email must be verified to create tasks', [], 403);
        }
        
        // Paksa Accept header JSON
        $request->headers->set('Accept', 'application/json');
        
        try {
            $validator = \Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'deadline' => 'required|date',
                'description' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', $validator->errors(), 422);
            }

            // Logika pembatasan task untuk user free
            if (strtolower($user->tier) === 'free') {
                $unfinishedCount = Task::where('userid', $user->id)
                    ->where('status', '!=', 'completed')
                    ->count();

                if ($unfinishedCount >= 3) {
                    return $this->errorResponse(
                        'Free account can only have 3 active tasks',
                        [],
                        403
                    );
                }
            }

            // Simpan task dengan format yang konsisten dengan web
            $task = Task::create([
                'userid' => $user->id,
                'name' => $request->name,
                'deadline' => $request->deadline,
                'description' => $request->description ?? '',
                'status' => 'pending', // Gunakan nilai default, bukan null
                'ispriority' => false,
            ]);

            return $this->successResponse('Task created successfully', $task, 201);
        } catch (\Exception $e) {
            \Log::error('Failed to create task: ' . $e->getMessage());
            return $this->errorResponse('Failed to create task: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Tampilkan detail task berdasarkan ID
     */
    public function show(Request $request, $task)
    {
        $task = Task::where('idtask', $task)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }
        
        return $this->successResponse('Task retrieved successfully', $task);
    }

    /**
     * Update task yang sudah ada
     */
    public function update(Request $request, $idtask)
    {
        $validator = \Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'deadline' => 'sometimes|required|date',
            'description' => 'sometimes|nullable|string',
            'status' => 'sometimes|in:pending,in_progress,completed',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('Validation failed', $validator->errors(), 422);
        }

        $task = Task::where('idtask', $idtask)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }

        // Update hanya field yang dikirimkan
        $updateData = $request->only(['name', 'deadline', 'description', 'status']);
        $task->update($updateData);

        return $this->successResponse('Task updated successfully', $task);
    }

    /**
     * Hapus task
     */
    public function destroy(Request $request, $idtask)
    {
        $task = Task::where('idtask', $idtask)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }
        
        $task->delete();
        
        return $this->successResponse('Task deleted successfully');
    }

    /**
     * Toggle prioritas task
     */
    public function togglePriority(Request $request, $idtask)
    {
        $task = Task::where('idtask', $idtask)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }
        
        $task->ispriority = !$task->ispriority;
        $task->save();
        
        return $this->successResponse('Task priority toggled successfully', $task);
    }

    /**
     * Toggle status task (selesai/belum)
     */
    public function toggleStatus(Request $request, $idtask)
    {
        $task = Task::where('idtask', $idtask)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }
        
        // Toggle status sesuai format web
        $task->status = ($task->status === 'completed') ? 'pending' : 'completed';
        $task->save();
        
        return $this->successResponse('Task status toggled successfully', $task);
    }
}