"""Render the isolated demonstration transcript as a video. Not a desktop capture."""

from pathlib import Path
import subprocess

from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[1]
text = (ROOT / "security" / "MediGuide_Audit_Trail_Post_Hardening_Evidence" / "demo-transcript.txt").read_text(encoding="utf-8").strip().splitlines()
frames = ROOT / "security" / "MediGuide_Audit_Trail_Post_Hardening_Evidence" / "demo-frames"
frames.mkdir(exist_ok=True)
font = ImageFont.truetype(r"C:\Windows\Fonts\consola.ttf", 22)
title = ImageFont.truetype(r"C:\Windows\Fonts\consola.ttf", 20)

groups = []
current = []
for line in text:
    if line.startswith("STEP ") and current:
        groups.append(current)
        current = [line]
    else:
        current.append(line)
if current:
    groups.append(current)

shown = []
paths = []
for index, group in enumerate(groups):
    shown.extend(group)
    image = Image.new("RGB", (1280, 720), (12, 18, 28))
    draw = ImageDraw.Draw(image)
    draw.text((40, 24), "Isolated audit demonstration transcript | not a desktop capture", font=title, fill=(180, 200, 214))
    y = 70
    for line in shown[-18:]:
        draw.text((40, y), line[:110], font=font, fill=(220, 235, 224))
        y += 32
    path = frames / f"frame-{index:02d}.png"
    image.save(path)
    paths.append(path)

concat = frames / "list.txt"
concat.write_text(
    "".join(f"file '{path.as_posix()}'\nduration 14\n" for path in paths) + f"file '{paths[-1].as_posix()}'\n",
    encoding="utf-8",
)
output = ROOT / "security" / "MediGuide_Audit_Trail_Security_Demo.mp4"
ffmpeg = ROOT.parent / "docs" / "capstone" / "demo-recordings" / "node_modules" / "ffmpeg-static" / "ffmpeg.exe"
# ROOT is docs/, parent is the project.
ffmpeg = ROOT.parent / "docs" / "capstone" / "demo-recordings" / "node_modules" / "ffmpeg-static" / "ffmpeg.exe"
subprocess.check_call([
    str(ffmpeg), "-y", "-f", "concat", "-safe", "0", "-i", str(concat),
    "-vf", "fps=30", "-c:v", "libx264", "-pix_fmt", "yuv420p", str(output),
])
print(output)
print(output.stat().st_size)
