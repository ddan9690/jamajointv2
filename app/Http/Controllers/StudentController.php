<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Services\ExamSnapshotInvalidator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class StudentController extends Controller
{
    public function store(Request $request, School $school, string $slug, Stream $stream, string $streamSlug)
    {
        $this->checkStream($school, $slug, $stream, $streamSlug);

        $data = $request->validate([
            'admission_number' => [
                'required', 'string', 'max:30',
                Rule::unique('students', 'admission_number')->where('school_id', $school->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(Student::GENDERS)],
        ]);

        Student::create($data + [
            'school_id' => $school->id,
            'form_id' => $stream->form_id,
            'stream_id' => $stream->id,
        ]);

        return back();
    }

    /** Finds students of this school by name or admission number. */
    public function search(Request $request, School $school, string $slug)
    {
        abort_unless($school->slug === $slug, 404);

        $term = trim((string) $request->input('q', ''));

        if ($term === '') {
            return response()->json([]);
        }

        return Student::where('school_id', $school->id)
            ->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('admission_number', 'like', "%{$term}%"))
            ->with(['form:id,name', 'stream:id,name'])
            ->orderByRaw('LENGTH(admission_number), admission_number')
            ->limit(20)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'gender' => $s->gender,
                'admission_number' => $s->admission_number,
                'form' => $s->form?->name,
                'stream' => $s->stream?->name,
            ]);
    }

    public function edit(School $school, string $slug, Stream $stream, string $streamSlug, Student $student)
    {
        $this->check($school, $slug, $stream, $streamSlug, $student);

        return Inertia::render('Students/Edit', [
            'school' => $school->only('id', 'slug', 'name'),
            'stream' => ['id' => $stream->id, 'slug' => $stream->slug, 'name' => $stream->name, 'form' => $stream->form->name],
            'student' => $student->only('id', 'admission_number', 'name', 'gender', 'stream_id'),
            'streams' => Stream::where('school_id', $school->id)
                ->where('form_id', $stream->form_id)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, School $school, string $slug, Stream $stream, string $streamSlug, Student $student)
    {
        $this->check($school, $slug, $stream, $streamSlug, $student);

        $data = $request->validate([
            'admission_number' => [
                'required', 'string', 'max:30',
                Rule::unique('students', 'admission_number')
                    ->where('school_id', $school->id)
                    ->ignore($student->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(Student::GENDERS)],
            'stream_id' => [
                'required',
                Rule::exists('streams', 'id')
                    ->where('school_id', $school->id)
                    ->where('form_id', $stream->form_id),
            ],
        ]);

        $student->update($data);

        return redirect()->route('schools.streams.show', [$school->id, $school->slug, $stream->id, $stream->slug]);
    }

    /** Deletes one student of this school (used by the student search on the school page). */
    public function destroy(School $school, string $slug, Student $student)
    {
        abort_unless($school->slug === $slug, 404);
        abort_unless($student->school_id === $school->id, 404);

        $student->delete();

        return response()->json(['deleted' => true]);
    }

    /** Deletes the selected students of this stream. */
    public function destroyMany(Request $request, School $school, string $slug, Stream $stream, string $streamSlug)
    {
        $this->checkStream($school, $slug, $stream, $streamSlug);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        // Only students that really belong to this stream can be deleted
        $deleted = Student::where('stream_id', $stream->id)->whereIn('id', $data['ids'])->delete();

        if ($deleted > 0) {
            app(ExamSnapshotInvalidator::class)->invalidateForSchoolAndForm(
                $school->id,
                $stream->form_id,
                'students_deleted'
            );
        }

        return back();
    }

    private function checkStream(School $school, string $slug, Stream $stream, string $streamSlug): void
    {
        abort_unless($school->slug === $slug, 404);
        abort_unless($stream->school_id === $school->id && $stream->slug === $streamSlug, 404);
    }

    private function check(School $school, string $slug, Stream $stream, string $streamSlug, Student $student): void
    {
        $this->checkStream($school, $slug, $stream, $streamSlug);
        abort_unless($student->stream_id === $stream->id, 404);
    }
}