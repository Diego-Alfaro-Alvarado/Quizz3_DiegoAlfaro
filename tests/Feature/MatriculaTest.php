<?php

use App\Models\Curso;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\EstudianteMatriculado;
use App\Models\Grupo;
use Illuminate\Database\QueryException;

mutates(Grupo::class);

function cursoIF6100(): Curso
{
    return Curso::factory()->create([
        'sigla' => 'IF6100',
        'nombre_curso' => 'Análisis y Diseño de Sistemas',
        'creditos' => 4,
    ]);
}

function grupo01(): Grupo
{
    return Grupo::factory()->for(cursoIF6100())->create([
        'numero_ciclo' => 2,
        'ano' => 2026,
        'numero_grupo' => 1,
        'abierto' => false,
    ]);
}

function docente1001(): Docente
{
    return Docente::factory()->create([
        'cod_empleado' => 1001,
        'nombre_empleado' => 'Ana',
        'apellidos_empleado' => 'Mora Vargas',
    ]);
}

function docente1002(): Docente
{
    return Docente::factory()->create([
        'cod_empleado' => 1002,
        'nombre_empleado' => 'Luis',
        'apellidos_empleado' => 'Rojas Solano',
    ]);
}

function estudianteC12345(Docente $consejero): Estudiante
{
    return Estudiante::factory()->for($consejero, 'consejero')->create([
        'carne' => 'C12345',
        'nombre' => 'María',
        'apellidos' => 'Solís Quesada',
    ]);
}

function matriculaDe(Grupo $grupo, Estudiante $estudiante): ?EstudianteMatriculado
{
    return EstudianteMatriculado::where('grupo_id', $grupo->id)
        ->where('estudiante_id', $estudiante->id)
        ->first();
}

test('CP-07 un grupo sin docente no se abre aunque tenga cupo completo', function () {
    $grupo = grupo01();

    Estudiante::factory()->count(20)->create()->each(fn (Estudiante $estudiante) => $grupo->matricular($estudiante));

    expect($grupo->docentes()->count())->toBe(0)
        ->and($grupo->estudiantes()->count())->toBe(20)
        ->and($grupo->puedeAbrirse())->toBeFalse();

    expect(fn () => $grupo->abrir())->toThrow(DomainException::class);

    expect($grupo->fresh()->abierto)->toBeFalse();
    $this->assertDatabaseHas('grupos', ['id' => $grupo->id, 'abierto' => false]);
});

test('CP-08 un estudiante queda ligado a su profesor consejero', function () {
    $docente = docente1001();

    expect($docente->estudiantes)->toHaveCount(0);

    $estudiante = estudianteC12345($docente);

    expect($estudiante->consejero->cod_empleado)->toBe(1001);

    $aconsejados = $docente->fresh()->estudiantes;

    expect($aconsejados)->toHaveCount(1)
        ->and($aconsejados->first()->carne)->toBe('C12345');

    $this->assertDatabaseHas('estudiantes', ['carne' => 'C12345', 'consejero_id' => $docente->id]);
});

test('CP-09 cambiar de consejero reemplaza al anterior, no lo suma', function () {
    $docente1001 = docente1001();
    $docente1002 = docente1002();
    $estudiante = estudianteC12345($docente1001);

    $estudiante->cambiarConsejero($docente1002);

    $docente1001 = $docente1001->fresh();
    $docente1002 = $docente1002->fresh();

    expect($estudiante->fresh()->consejero->cod_empleado)->toBe(1002)
        ->and($docente1001->estudiantes)->toHaveCount(0)
        ->and($docente1002->estudiantes)->toHaveCount(1);

    expect(Estudiante::where('carne', 'C12345')->count())->toBe(1);
    $this->assertDatabaseHas('estudiantes', ['carne' => 'C12345', 'consejero_id' => $docente1002->id]);
});

test('CP-10 al matricular, la nota queda vacía', function () {
    $grupo = grupo01();
    $estudiante = estudianteC12345(docente1001());

    $grupo->matricular($estudiante);

    $pivot = $grupo->estudiantes->first()->pivot;

    expect($pivot)->toBeInstanceOf(EstudianteMatriculado::class)
        ->and($pivot->nota)->toBeNull();

    $this->assertDatabaseCount('estudiantes_matriculados', 1);
    $this->assertDatabaseHas('estudiantes_matriculados', [
        'grupo_id' => $grupo->id,
        'estudiante_id' => $estudiante->id,
    ]);
});

test('CP-11 registrar la nota al finalizar el curso', function () {
    $grupo = grupo01();
    $estudiante = estudianteC12345(docente1001());
    $grupo->matricular($estudiante);

    $antes = matriculaDe($grupo, $estudiante);

    expect($antes->nota)->toBeNull();

    $grupo->registrarNota($estudiante, 8.5);

    $despues = matriculaDe($grupo, $estudiante);

    expect($despues->nota)->toBe(8.5)
        ->and($despues->nota)->toBeFloat()
        ->and($despues->grupo_id)->toBe($antes->grupo_id)
        ->and($despues->estudiante_id)->toBe($antes->estudiante_id)
        ->and($despues->created_at)->toEqual($antes->created_at);

    $this->assertDatabaseCount('estudiantes_matriculados', 1);
});

test('CP-12 rechaza notas menores que 0 o mayores que 10', function (float $valor) {
    $grupo = grupo01();
    $estudiante = estudianteC12345(docente1001());
    $grupo->matricular($estudiante);

    expect(fn () => $grupo->registrarNota($estudiante, $valor))->toThrow(InvalidArgumentException::class);

    expect(matriculaDe($grupo, $estudiante)->nota)->toBeNull();
})->with([-1, 10.5]);

test('CP-13 un estudiante no se matricula dos veces en el mismo grupo', function () {
    $grupo = grupo01();
    $estudiante = estudianteC12345(docente1001());

    $grupo->matricular($estudiante);

    expect(fn () => $grupo->matricular($estudiante))->toThrow(QueryException::class);

    expect(EstudianteMatriculado::where('grupo_id', $grupo->id)->where('estudiante_id', $estudiante->id)->count())->toBe(1);
});
