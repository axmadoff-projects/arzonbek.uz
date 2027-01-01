"""Обновление цен Uzum: собрать, проверить, отправить uzum-api/*.json в main. Полный сбор идёт около 3 часов.

Запуск: python tools/uzum/update.py            (все разделы)
        python tools/uzum/update.py ac tv      (только названные)
Не собравшийся раздел остаётся прежним. Лог: storage/uzum-update.log.
"""
import ctypes
import msvcrt
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import time

TOOLS = pathlib.Path(__file__).resolve().parent
REPO = TOOLS.parents[1]
LOG = REPO / "storage" / "uzum-update.log"
# раздел сайта -> (команда сборщика, имя файла, который он пишет)
SECTIONS = {
    "phones": (["uzum_smartphones.py"], "smartphones.json"),
    "laptops": (["uzum_laptops.py"], "laptops.json"),
    **{kind: (["uzum_sections.py", name], f"{name}.json")
       for kind, name in (("tablets", "tablets"), ("tv", "tv"), ("fridge", "fridges"), ("washer", "washers"),
                          ("ac", "air_conditioners"), ("vacuum", "vacuums"))},
}
GIT = shutil.which("git") or r"C:\Program Files\Git\cmd\git.exe"
# Без окон: если вход в GitHub устарел, отправка завершится ошибкой в логе.
ENV = {**os.environ, "GIT_TERMINAL_PROMPT": "0", "GCM_INTERACTIVE": "never", "PYTHONUTF8": "1",
       "PYTHONDONTWRITEBYTECODE": "1"}


def log(text):
    LOG.parent.mkdir(exist_ok=True)
    with LOG.open("a", encoding="utf-8") as f:
        f.write(f"{time.strftime('%Y-%m-%d %H:%M:%S')} {text}\n")
    print(text, flush=True)


def run(*cmd, cwd=REPO, check=True):
    r = subprocess.run([str(x) for x in cmd], cwd=cwd, env=ENV, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                       stderr=subprocess.STDOUT, encoding="utf-8", errors="replace",
                       creationflags=subprocess.CREATE_NO_WINDOW)
    if r.returncode:
        log(f"{' '.join(str(x) for x in cmd[1:])} -> код {r.returncode}\n{r.stdout.strip()[-2000:]}")
        if check:
            raise RuntimeError(f"не удалось: {cmd[1]} {cmd[2] if len(cmd) > 2 else ''}")
    return r.returncode


def pull():
    if run(GIT, "pull", "--ff-only", "origin", "main", check=False):
        if run(GIT, "pull", "--rebase", "origin", "main", check=False):
            run(GIT, "rebase", "--abort", check=False)
            raise RuntimeError("не удалось обновить main")


def main(kinds):
    run(GIT, "switch", "main")
    pull()
    with tempfile.TemporaryDirectory() as tmp:
        tmp = pathlib.Path(tmp)
        for script in TOOLS.glob("*uzum*.py"):
            shutil.copy(script, tmp)  # сборщики пишут файлы рядом с собой
        for test in tmp.glob("test_*.py"):
            run(sys.executable, "-B", test, cwd=tmp)
        ready, failed = {}, []
        for kind in kinds:
            args, output = SECTIONS[kind]
            log(f"раздел {kind}")
            if run(sys.executable, "-B", *args, cwd=tmp, check=False) or not (tmp / output).exists():
                failed.append(kind)
            else:
                ready[kind] = tmp / output
        pull()  # за часы сбора в main могли прийти другие цены
        (REPO / "uzum-api").mkdir(exist_ok=True)
        for kind, path in ready.items():
            shutil.copy(path, REPO / "uzum-api" / f"{kind}.json")
    if ready:
        paths = [f"uzum-api/{kind}.json" for kind in ready]
        run(GIT, "add", "--", *paths)
        run(GIT, "commit", "-m", f"Uzum prices {time.strftime('%Y-%m-%d %H:%M')}", "--", *paths)
        if run(GIT, "push", "origin", "main", check=False):
            pull()
            run(GIT, "push", "origin", "main")
        log(f"отправлено разделов: {len(ready)}")
    if failed:
        raise RuntimeError(f"не собраны разделы: {', '.join(failed)}")


if __name__ == "__main__":
    wanted = sys.argv[1:] or list(SECTIONS)
    if unknown := set(wanted) - set(SECTIONS):
        sys.exit(f"нет такого раздела: {', '.join(unknown)}")
    (REPO / "storage").mkdir(exist_ok=True)
    held = (REPO / "storage" / "uzum.lock").open("a")
    try:
        msvcrt.locking(held.fileno(), msvcrt.LK_NBLCK, 1)
    except OSError:
        log("ПРОПУСК: предыдущий сбор ещё идёт")
        sys.exit(0)
    log("СТАРТ")
    # сбор идёт часами: не даём компьютеру уснуть, пока скрипт работает
    ctypes.windll.kernel32.SetThreadExecutionState(0x80000001)
    try:
        main(wanted)
    except Exception as e:
        log(f"ОШИБКА: {e}")
        sys.exit(1)
