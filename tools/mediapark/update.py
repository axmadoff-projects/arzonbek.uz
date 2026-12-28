"""Ежечасное обновление цен Mediapark: собрать, проверить, отправить mediapark/*.json в main.

Запускает Планировщик Windows (задача "Arzonbek Mediapark"). Лог: storage/mediapark-update.log.
Если собраны не все три файла, в main ничего не уходит.
"""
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


def main():
    run(GIT, "switch", "main")
    pull()
    run(PYTHON, TOOLS / "test_collect.py")
    with tempfile.TemporaryDirectory() as tmp:
        tmp = pathlib.Path(tmp)
        for name in FILES:  # из прежних файлов сборщик берёт уже известную память
            shutil.copy(REPO / "mediapark" / name, tmp)
        run(PYTHON, TOOLS / "collect.py", tmp)
        for name in FILES:
            shutil.copy(tmp / name, REPO / "mediapark" / name)
    paths = [f"mediapark/{name}" for name in FILES]
    run(GIT, "commit", "-m", f"Mediapark prices {time.strftime('%Y-%m-%d %H:%M')}", "--", *paths)
    if run(GIT, "push", "origin", "main", check=False):
        pull()
        run(GIT, "push", "origin", "main")
    log("ГОТОВО: цены отправлены в main")


if __name__ == "__main__":
    if LOG.exists() and LOG.stat().st_size > 500_000:
        LOG.replace(LOG.with_suffix(".old.log"))
    log("СТАРТ")
    try:
        main()
    except Exception as e:
        log(f"ОШИБКА, сайт остаётся с прежними ценами: {e}")
        sys.exit(1)
