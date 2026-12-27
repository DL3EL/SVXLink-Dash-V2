import asyncio
import base64
import hashlib
import os
import struct
import subprocess

HOST = "127.0.0.1"
PORT = 8085
RATE = 48000
CHUNK = 4096
WS_GUID = "258EAFA5-E914-47DA-95CA-C5AB0DC85B11"

def set_sql(open_sql: bool):
    try:
        fd = os.open("/tmp/web_sql", os.O_WRONLY | os.O_NONBLOCK)
        os.write(fd, b"O" if open_sql else b"Z")
        os.close(fd)
    except Exception as e:
        print("SQL PTY Fehler:", e)

def send_dtmf(digit: str):
    try:
        fd = os.open("/tmp/dtmf_svx", os.O_WRONLY | os.O_NONBLOCK)
        os.write(fd, digit.strip().encode())
        os.close(fd)
    except Exception as e:
        print("DTMF PTY Fehler:", e)

def cleanup_audio():
    subprocess.run(["pkill", "-9", "-f", "Loopback,0,3"], stderr=subprocess.DEVNULL)
    subprocess.run(["pkill", "-9", "-f", "Loopback,1,2"], stderr=subprocess.DEVNULL)

def build_ws_frame(payload: bytes, opcode: int = 0x2) -> bytes:
    header = bytearray([0x80 | opcode])
    length = len(payload)
    if length < 126:
        header.append(length)
    elif length < 65536:
        header.append(126)
        header.extend(struct.pack("!H", length))
    else:
        header.append(127)
        header.extend(struct.pack("!Q", length))
    return bytes(header) + payload

async def read_ws_frame(reader: asyncio.StreamReader):
    hdr = await reader.readexactly(2)
    opcode = hdr[0] & 0x0F
    masked = (hdr[1] & 0x80) != 0
    length = hdr[1] & 0x7F
    if length == 126:
        length = struct.unpack("!H", await reader.readexactly(2))[0]
    elif length == 127:
        length = struct.unpack("!Q", await reader.readexactly(8))[0]
    mask = await reader.readexactly(4) if masked else b""
    data = bytearray(await reader.readexactly(length))
    if masked:
        for i in range(length):
            data[i] ^= mask[i % 4]
    return opcode, bytes(data)

async def handle_client(reader: asyncio.StreamReader, writer: asyncio.StreamWriter):
    try:
        request = await reader.readuntil(b"\r\n\r\n")
        headers = {}
        for line in request.decode("utf-8", errors="ignore").split("\r\n")[1:]:
            if ":" in line:
                k, v = line.split(":", 1)
                headers[k.strip().lower()] = v.strip()

        ws_key = headers.get("sec-websocket-key")
        if not ws_key:
            writer.close()
            return

        accept_key = base64.b64encode(
            hashlib.sha1((ws_key + WS_GUID).encode()).digest()
        ).decode()

        response = (
            "HTTP/1.1 101 Switching Protocols\r\n"
            "Upgrade: websocket\r\n"
            "Connection: Upgrade\r\n"
            f"Sec-WebSocket-Accept: {accept_key}\r\n\r\n"
        )
        writer.write(response.encode())
        await writer.drain()

        cleanup_audio()
        await asyncio.sleep(0.1)
        print("Browser verbunden!")

        rx_proc = await asyncio.create_subprocess_exec(
            "arecord", "-D", "plughw:Loopback,0,3", "-f", "S16_LE", "-r", str(RATE), "-c", "1", "-t", "raw", "-q",
            stdout=asyncio.subprocess.PIPE
        )
        tx_proc = await asyncio.create_subprocess_exec(
            "aplay", "-D", "plughw:Loopback,1,2", "-f", "S16_LE", "-r", str(RATE), "-c", "1", "-t", "raw", "-q",
            stdin=asyncio.subprocess.PIPE
        )

        async def send_rx():
            try:
                while True:
                    data = await rx_proc.stdout.read(CHUNK)
                    if not data:
                        break
                    writer.write(build_ws_frame(data, opcode=0x2))
                    await writer.drain()
            except Exception:
                pass

        rx_task = asyncio.create_task(send_rx())

        try:
            while True:
                opcode, payload = await read_ws_frame(reader)
                if opcode == 0x8:  # Close
                    break
                elif opcode == 0x2 and payload:  # Binary (Audio)
                    if tx_proc.stdin:
                        tx_proc.stdin.write(payload)
                        await tx_proc.stdin.drain()
                elif opcode == 0x1 and payload:  # Text (Steuerbefehle)
                    cmd = payload.decode("utf-8", errors="ignore")
                    if cmd == "PTT_ON":
                        set_sql(True)
                    elif cmd == "PTT_OFF":
                        set_sql(False)
                    elif cmd.startswith("DTMF:"):
                        send_dtmf(cmd.split(":", 1)[1])
        finally:
            set_sql(False)
            rx_task.cancel()
            if tx_proc.stdin:
                tx_proc.stdin.close()
            cleanup_audio()
            print("Browser getrennt.")
    except Exception:
        pass
    finally:
        writer.close()

async def main():
    server = await asyncio.start_server(handle_client, HOST, PORT)
    print(f"Web-Transceiver Backend läuft auf {HOST}:{PORT}")
    async with server:
        await server.serve_forever()

if __name__ == "__main__":
    asyncio.run(main())
