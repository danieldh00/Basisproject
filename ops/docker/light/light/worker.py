"""Computes the light of the rooms that the app puts in the shared folder (ADR 0104).

/light/<room>/<revision>/ is one job. The app writes part-000, part-001, … and then job.json; this program unpacks them,
computes one map after another, writes status.json for the page and leaves the finished parts in out/. The app places
them and removes the folder. No network, no secrets, and nothing from a job is run as a program. A finished map stays,
so after a restart the work goes on where it was.
"""
import hashlib
import json
import math
import os
import pathlib
import re
import shutil
import subprocess
import sys
import time
import zipfile

ROOT = pathlib.Path(os.environ.get('LIGHT_DIR', '/light'))
HERE = pathlib.Path(__file__).parent
MEMBERS = {'scene.blend': 400, 'plan.json': 4, 'masks.npz': 100, 'room.kamer': 40}  # MB, unpacked
STEP_ID = re.compile(r'[A-Za-z0-9_-]{1,60}')
TRIES = 3
FORMAT = 1  # as HouseLight::FORMAT in the app and the tag of this image
ENCODE_SECONDS = 240
BEAT = pathlib.Path('/tmp/beat')


def threads() -> int:
    """As many as the limit of the container allows, so the limit is not reached by stopping and starting."""
    try:
        quota, period = pathlib.Path('/sys/fs/cgroup/cpu.max').read_text().split()
        if quota != 'max':
            return max(1, math.ceil(int(quota) / int(period)))
    except (OSError, ValueError):
        pass
    return os.cpu_count() or 1


def write(path: pathlib.Path, value: dict) -> None:
    """In one go, so the app never reads half a file."""
    new = path.with_suffix('.new')
    new.write_text(json.dumps(value))
    new.replace(path)


class Job:
    def __init__(self, folder: pathlib.Path) -> None:
        self.folder = folder
        self.asked = json.loads((folder / 'job.json').read_text())
        try:
            self.state = json.loads((folder / 'status.json').read_text())
        except (OSError, ValueError):
            self.state = {}

    def tell(self, **news: object) -> None:
        self.state.update(news, updated_at=int(time.time()))
        write(self.folder / 'status.json', self.state)
        BEAT.touch()

    def unpack(self) -> dict:
        """Only the files that belong in it, none larger than it may be."""
        whole = self.folder / 'whole.zip'
        if not (self.folder / 'plan.json').exists():
            digest = hashlib.sha256()
            with whole.open('wb') as out:
                for n in range(int(self.asked['parts'])):
                    data = (self.folder / f'part-{n:03d}').read_bytes()
                    digest.update(data)
                    out.write(data)
            if digest.hexdigest() != self.folder.name:
                raise ValueError('package is damaged')
            with zipfile.ZipFile(whole) as z:
                # The plan comes last: once it is there, so is the rest.
                for name in sorted(MEMBERS, key=lambda n: n == 'plan.json'):
                    if z.getinfo(name).file_size > MEMBERS[name] * 1024 * 1024:
                        raise ValueError(f'{name} is too large')
                    with z.open(name) as src, (self.folder / f'{name}.new').open('wb') as out:
                        shutil.copyfileobj(src, out)
                    (self.folder / f'{name}.new').replace(self.folder / name)
            whole.unlink()
            for part in self.folder.glob('part-*'):
                part.unlink()
        plan = json.loads((self.folder / 'plan.json').read_text())
        if plan.get('version') != FORMAT:
            raise ValueError('another version of the package')
        if not all(STEP_ID.fullmatch(s['id']) for s in plan['steps']):
            raise ValueError('bad step name')
        return plan

    def run(self, command: list[str], done: float, seconds: float, total: float, speed: float) -> bool:
        """Runs one part of the work and keeps the page informed; false when it failed."""
        began = time.monotonic()
        child = subprocess.Popen([sys.executable, *command], stdin=subprocess.DEVNULL)
        try:
            while child.poll() is None:
                if not (self.folder / 'job.json').exists():
                    return False
                spent = (time.monotonic() - began) / speed
                now = done + min(spent, seconds * .97)
                self.tell(progress=round(now / total, 4), left=round((total - now) * speed))
                time.sleep(5)
        finally:
            if child.poll() is None:
                child.kill()
                child.wait()
        return child.returncode == 0

    def work(self) -> None:
        plan = self.unpack()
        maps = self.folder / 'done'
        maps.mkdir(exist_ok=True)
        total = sum(float(s['seconds']) for s in plan['steps']) + ENCODE_SECONDS
        done, spent = 0.0, float(self.state.get('spent', 0))
        self.tell(state='running', started_at=self.state.get('started_at', int(time.time())))
        for step in plan['steps']:
            out, seconds = maps / f"{step['id']}.npy", float(step['seconds'])
            if not out.exists():
                # How this computer compares to the one the estimates came from.
                speed = spent / done if done > 0 and spent > 0 else 1.0
                began = time.monotonic()
                self.attempt([str(HERE / 'bake.py'), str(self.folder / 'scene.blend'), str(self.folder / 'plan.json'), step['id'], f'{out}.new', str(threads())],
                             done, seconds, total, speed)
                pathlib.Path(f'{out}.new').replace(out)
                spent += time.monotonic() - began
                self.state['spent'] = round(spent, 1)
            done += seconds
        self.attempt([str(HERE / 'encode.py'), str(self.folder)], done, ENCODE_SECONDS, total, spent / done if spent else 1.0)
        self.tell(state='done', progress=1, left=0)
        for heavy in ('scene.blend', 'masks.npz', 'room.kamer'):
            (self.folder / heavy).unlink(missing_ok=True)
        shutil.rmtree(maps)

    def attempt(self, command: list[str], done: float, seconds: float, total: float, speed: float) -> None:
        for _ in range(TRIES):
            if self.run(command, done, seconds, total, speed):
                return
            if not (self.folder / 'job.json').exists():
                raise FileNotFoundError('the job was withdrawn')
            time.sleep(5)
        raise RuntimeError(f'{pathlib.Path(command[0]).name} failed {TRIES} times')


def next_job() -> Job | None:
    """The one that waits longest and is neither done nor failed."""
    waiting = []
    for asked in ROOT.glob('*/*/job.json'):
        try:
            job = Job(asked.parent)
        except (OSError, ValueError):
            continue
        if job.state.get('state') not in ('done', 'failed'):
            waiting.append((asked.stat().st_mtime, str(asked), job))
    return min(waiting)[2] if waiting else None


def main(once: bool) -> None:
    while True:
        BEAT.touch()
        job = next_job()
        if job is not None:
            print(f'light: start {job.folder.parent.name}', flush=True)
            try:
                job.work()
                print(f'light: finished {job.folder.parent.name}', flush=True)
            except Exception as error:  # one bad job must not stop the next
                print(f'light: {job.folder.parent.name} stopped: {error}', file=sys.stderr, flush=True)
                if (job.folder / 'job.json').exists():
                    job.tell(state='failed', left=None)
                    if once:
                        sys.exit(1)
        elif once:
            return
        else:
            time.sleep(10)


if __name__ == '__main__':
    main('--once' in sys.argv)
