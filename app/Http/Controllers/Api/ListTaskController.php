<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Models\ListTask;
use App\Models\Task;
use Illuminate\Http\Request;

class ListTaskController extends BaseController
{
    /**
     * Menampilkan daftar list task untuk task tertentu
     */
    public function index(Request $request, $idtask)
    {
        $task = Task::where('idtask', $idtask)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$task) {
            return $this->errorResponse('Task not found', [], 404);
        }
        
        $listTasks = $task->listTasks()->latest()->get();
        
        return $this->successResponse('List tasks retrieved successfully', $listTasks);
    }

    /**
     * Menyimpan list task baru
     */
    public function store(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'idtask' => 'required|exists:tasks,idtask',
            'listname' => 'required',
            'date' => 'required|date',
            'time' => 'required',
            'description' => 'nullable',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('Validation failed', $validator->errors(), 422);
        }

        $user = $request->user();
        
        try {
            $task = Task::where('idtask', $request->idtask)
                ->where('userid', $user->id)
                ->first();
            
            if (!$task) {
                return $this->errorResponse('Task not found or you do not have permission', [], 403);
            }

            // Hitung jumlah list task yang sudah dibuat untuk task ini
            $existingListCount = $task->listTasks()->count();

            // Jika tier akun free dan sudah ada 3 list task, tolak
            if (strtoupper($user->tier) === 'FREE' && $existingListCount >= 3) {
                return $this->errorResponse(
                    'Free account can only create 3 list tasks per task',
                    [],
                    403
                );
            }

            // Jika lolos pengecekan, simpan data
            $listTask = ListTask::create([
                'idtask' => $request->idtask,
                'userid' => $user->id,
                'listname' => $request->listname,
                'date' => $request->date,
                'time' => $request->time,
                'description' => $request->description ?? '',
                'isdone' => false,
            ]);

            return $this->successResponse('List task created successfully', $listTask, 201);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to create list task: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Menampilkan detail list task
     */
    public function show(Request $request, $id)
    {
        $listTask = ListTask::where('id', $id)
            ->where('userid', $request->user()->id)
            ->first();
            
        if (!$listTask) {
            return $this->errorResponse('List task not found', [], 404);
        }
        
        return $this->successResponse('List task retrieved successfully', $listTask);
    }

    /**
     * Memperbarui list task
     */
    public function update(Request $request, $id)
    {
        $validator = \Validator::make($request->all(), [
            'listname' => 'sometimes|required',
            'date' => 'sometimes|required|date',
            'time' => 'sometimes|required',
            'description' => 'nullable',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('Validation failed', $validator->errors(), 422);
        }

        try {
            $listTask = ListTask::where('id', $id)
                ->where('userid', $request->user()->id)
                ->first();
                
            if (!$listTask) {
                return $this->errorResponse('List task not found', [], 404);
            }

            // Update hanya field yang dikirimkan
            $updateData = $request->only(['listname', 'date', 'time', 'description']);
            $listTask->update($updateData);
            
            return $this->successResponse('List task updated successfully', $listTask);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to update list task: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Menghapus list task
     */
    public function destroy(Request $request, $id)
    {
        try {
            $listTask = ListTask::where('id', $id)
                ->where('userid', $request->user()->id)
                ->first();
                
            if (!$listTask) {
                return $this->errorResponse('List task not found', [], 404);
            }
            
            $listTask->delete();
            
            return $this->successResponse('List task deleted successfully');
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to delete list task: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Toggle status list task
     */
    public function toggleStatus(Request $request, $id)
    {
        try {
            $listTask = ListTask::where('id', $id)
                ->where('userid', $request->user()->id)
                ->first();
                
            if (!$listTask) {
                return $this->errorResponse('List task not found', [], 404);
            }
            
            $listTask->isdone = !$listTask->isdone;
            $listTask->save();
            
            return $this->successResponse('List task status toggled successfully', $listTask);
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to toggle list task status: ' . $e->getMessage(), [], 500);
        }
    }
}