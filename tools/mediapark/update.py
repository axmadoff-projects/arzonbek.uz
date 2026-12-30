"""Обновление цен Mediapark: собрать, проверить, отправить mediapark/*.json в main.

Без аргументов: телефоны, планшеты, ноутбуки (каждый час). С --catalog: весь каталог и остатки (раз в сутки).
Пока идёт один сбор, другой не начинается: часовой запуск пропускается, ночной ждёт.

Запускает Планировщик Windows (задачи "Arzonbek Mediapark" и "Arzonbek Mediapark Night"). Лог: storage/mediapark-update.log.
Часовой сбор: если собраны не все три файла, в main ничего не уходит. Ночной: неполный раздел остаётся прежним.
"""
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
LOG = REPO / "storage" / "mediapark-update.log"
CATALOG = REPO / "storage" / "mediapark-catalog"  # весь каталог, в git не попадает
FILES = ["phones.json", "tablets.json", "laptops.json"]
PYTHON = pathlib.Path(sys.executable).with_name("python.exe")
GIT = shutil.which("git") or r"C:\Program Files\Git\cmd\git.exe"
# Без окон: если вход в GitHub устарел, отправка завершится ошибкой в логе.
ENV = {**os.environ, "GIT_TERMINAL_PROMPT": "0", "GCM_INTERACTIVE": "never", "PYTHONUTF8": "1",
       "PYTHONDONTWRITEBYTECODE": "1"}


def log(text):
    with LOG.open("a", encoding="utf-8") as f:
        f.write(f"{time.strftime('%Y-%m-%d %H:%M:%S')} {text}\n")


def run(*cmd, check=True):
    r = subprocess.run([str(x) for x in cmd], cwd=REPO, env=ENV, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                       stderr=subprocess.STDOUT, encoding="utf-8", errors="replace",
                       creationflags=subprocess.CREATE_NO_WINDOW)
    if r.returncode or cmd[0] == PYTHON:
        log(f"{' '.join(str(x) for x in cmd[1:])} -> код {r.returncode}\n{r.stdout.strip()}")
    if check and r.returncode:
        raise RuntimeError(f"не удалось: {cmd[1]} {cmd[2] if len(cmd) > 2 else ''}")
    return r.returncode


def pull():
    """Обычно это fast-forward; rebase нужен, если прошлый коммит с ценами не отправился."""
    if run(GIT, "pull", "--ff-only", "origin", "main", check=False):
        if run(GIT, "pull", "--rebase", "origin", "main", check=False):
            run(GIT, "rebase", "--abort", check=False)
            raise RuntimeError("не удалось обновить main")


def lock(wait):
    """Файл, занятый до конца процесса, или None. Windows сама освободит его и после сбоя."""
    f = (REPO / "storage" / "mediapark.lock").open("a")
    while True:
        try:
            msvcrt.locking(f.fileno(), msvcrt.LK_NBLCK, 1)
            return f
        except OSError:
            if not wait:
                return None
            time.sleep(30)


def main(night):
    run(GIT, "switch", "main")
    pull()
    run(PYTHON, TOOLS / "test_collect.py")
    with tempfile.TemporaryDirectory() as tmp:
        tmp = pathlib.Path(tmp)
        # Из прежних файлов сборщик берёт уже известную память и прошлое число товаров.
        for old in (REPO / "mediapark").glob("*.json"):
            shutil.copy(old, tmp)
        run(PYTHON, TOOLS / "collect.py", tmp, check=not night)
        # Radius заодно с тем же запуском: сбой не мешает Mediapark, прежний файл остаётся.
        # В папку репозитория файл попадает только в конце: оборванный ночной сбор не оставит незакоммиченных правок.
        prices, fresh = REPO / "radius" / "pages.json", tmp / "radius.new"
        if prices.exists():
            shutil.copy(prices, fresh)
        radius = run(PYTHON, TOOLS.parent / "radius" / "radius.py", fresh, check=False) == 0
        if night:  # код 1: часть разделов неполная, их файлы остались прежними
            run(PYTHON, TOOLS / "catalog.py", CATALOG, tmp, check=False)
        names = [p.name for p in tmp.glob("*.json")] if night else FILES
        for name in names:
            shutil.copy(tmp / name, REPO / "mediapark" / name)
        if radius:
            shutil.copy(fresh, prices)
    paths = [f"mediapark/{name}" for name in names] + (["radius/pages.json"] if radius else [])
    run(GIT, "add", "--", *paths)
    run(GIT, "commit", "-m", f"Mediapark prices {time.strftime('%Y-%m-%d %H:%M')}", "--", *paths)
    if run(GIT, "push", "origin", "main", check=False):
        pull()
        run(GIT, "push", "origin", "main")
    log("ГОТОВО: цены отправлены в main")


if __name__ == "__main__":
    if LOG.exists() and LOG.stat().st_size > 500_000:
        LOG.replace(LOG.with_suffix(".old.log"))
    night = "--catalog" in sys.argv
    held = lock(wait=night)
    if not held:
        log("ПРОПУСК: идёт сбор всего каталога")
        sys.exit(0)
    log("СТАРТ, весь каталог" if night else "СТАРТ")
    try:
        main(night)
    except Exception as e:
        log(f"ОШИБКА, сайт остаётся с прежними ценами: {e}")
        sys.exit(1)
