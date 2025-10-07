import time
import json
import sys
import datetime
import os

from selenium import webdriver
from selenium.webdriver.chrome.service import Service
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By
from selenium.webdriver.common.keys import Keys
from selenium.webdriver.common.action_chains import ActionChains
from selenium.webdriver.support.ui import WebDriverWait
from selenium.webdriver.support import expected_conditions as EC
from datetime import datetime

LOG_FILE = "bot_log.txt"
RUTA_JSON = "mensajes_pendientes.json"

def log(msg):
    with open(LOG_FILE, "a", encoding="utf-8") as f:
        f.write(f"[{datetime.now().strftime('%Y-%m-%d %H:%M:%S')}] {msg}\n")

# -----------------------------
# INICIAR DRIVER (con proxy)
# -----------------------------
# El comportamiento:
# - Si NO hay PROXY_URL -> inicia Chrome normal.
# - Si hay PROXY_URL y NO hay PROXY_USER -> usa --proxy-server (sin auth).
# - Si hay PROXY_URL y hay PROXY_USER -> intenta usar selenium-wire para proxy con auth.
#
# Variables de entorno opcionales:
# PROXY_URL  -> "host:port" o "http://host:port" o "socks5://host:port"
# PROXY_TYPE -> "HTTP" o "SOCKS5" (opcional)
# PROXY_USER -> usuario (opcional)
# PROXY_PASS -> clave (opcional)

def iniciar_driver():
    proxy_url = os.getenv("PROXY_URL", "").strip()
    proxy_type = os.getenv("PROXY_TYPE", "HTTP").upper()
    proxy_user = os.getenv("PROXY_USER", "").strip()
    proxy_pass = os.getenv("PROXY_PASS", "").strip()

    chrome_options = Options()
    chrome_options.add_argument("--user-data-dir=C:\\selenium_profile_temp3")  # mantiene sesión
    chrome_options.add_argument("--start-maximized")
    chrome_options.add_argument("--no-sandbox")
    chrome_options.add_argument("--disable-dev-shm-usage")
    chrome_options.add_argument("--disable-gpu")
    chrome_options.binary_location = "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe"

    # Si no hay proxy configurado, retorna WebDriver normal
    if not proxy_url:
        return webdriver.Chrome(service=Service("chromedriver.exe"), options=chrome_options)

    # Si hay proxy pero SIN auth: usamos --proxy-server (simple)
    if proxy_url and not proxy_user:
        # Si viene sin esquema, asumimos HTTP (podés usar "socks5://host:port" si necesitás)
        if proxy_url.startswith("socks5://") or proxy_url.startswith("http://") or proxy_url.startswith("https://"):
            proxy_arg = proxy_url
        else:
            if proxy_type == "SOCKS5":
                proxy_arg = f"socks5://{proxy_url}"
            else:
                proxy_arg = f"http://{proxy_url}"
        chrome_options.add_argument(f"--proxy-server={proxy_arg}")
        log(f"Usando proxy sin auth: {proxy_arg}")
        return webdriver.Chrome(service=Service("chromedriver.exe"), options=chrome_options)

    # Si llegamos acá: proxy con auth -> intentamos usar selenium-wire
    try:
        from seleniumwire import webdriver as wire_webdriver
    except Exception as e:
        log("❌ selenium-wire no está instalado pero se necesitan credenciales de proxy. Instala con: pip install selenium-wire")
        raise RuntimeError("selenium-wire requerido para proxy con autenticación") from e

    # Build selenium-wire options
    # selenium-wire espera URL con esquema en cada campo
    def normalize_proxy(p):
        if p.startswith("http://") or p.startswith("https://") or p.startswith("socks5://"):
            return p
        # por defecto http
        return "http://" + p

    proxy_net = normalize_proxy(proxy_url)

    if proxy_user:
        # incluir auth en la URL
        # ejemplo: http://user:pass@host:port
        parsed = proxy_net.split("://", 1)
        scheme = parsed[0]
        hostpart = parsed[1]
        proxy_with_auth = f"{scheme}://{proxy_user}:{proxy_pass}@{hostpart}"
        proxy_entry = proxy_with_auth
    else:
        proxy_entry = proxy_net

    seleniumwire_options = {
        'proxy': {
            'http': proxy_entry,
            'https': proxy_entry,
            'no_proxy': 'localhost,127.0.0.1'
        }
    }

    log(f"Usando selenium-wire proxy: {proxy_entry}")
    driver = wire_webdriver.Chrome(service=Service("chromedriver.exe"),
                                   options=chrome_options,
                                   seleniumwire_options=seleniumwire_options)
    return driver

# -----------------------------
# Resto de tus funciones (sin cambios relevantes)
# -----------------------------
def cargar_mensajes():
    with open(RUTA_JSON, "r", encoding="utf-8") as f:
        todos = json.load(f)
    pendientes = [m for m in todos if not m.get("enviado", False)]
    return pendientes, todos

def guardar_mensajes_actualizados(mensajes):
    with open(RUTA_JSON, "w", encoding="utf-8") as f:
        json.dump(mensajes, f, ensure_ascii=False, indent=4)

def esperar_carga_inicial(driver, timeout=180):
    """Espera automática a que WhatsApp Web termine de cargar los chats."""
    log("⌛ Esperando que WhatsApp Web termine de cargar los chats...")

    try:
        WebDriverWait(driver, timeout).until(
            EC.presence_of_element_located((By.XPATH, "//div[@id='app']//header"))
        )

        # Si aparece el texto "Cargando chats..." espera a que desaparezca
        try:
            WebDriverWait(driver, 10).until_not(
                EC.presence_of_element_located((By.XPATH, "//span[contains(text(),'Cargando chats')]"))
            )
        except:
            pass

        log("✅ WhatsApp Web listo.")

    except Exception as e:
        log(f"⚠️ Timeout esperando que WhatsApp Web cargue completamente: {e}")

def abrir_chat(driver, numero):
    """Abre el chat directo usando la URL de WhatsApp Web"""
    try:
        driver.get(f"https://web.whatsapp.com/send?phone={numero}&text&app_absent=0")

        WebDriverWait(driver, 30).until(
            EC.any_of(
                EC.presence_of_element_located((By.XPATH, "//footer")), 
                EC.presence_of_element_located((By.XPATH, "//div[contains(@data-visualcompletion,'dismissible')]"))  
            )
        )

        try:
            driver.find_element(By.XPATH, "//div[contains(text(),'número de teléfono compartido')]")
            log(f"❌ Número inválido: {numero}")
            return False
        except:
            log(f"🟢 Chat abierto con {numero}")
            time.sleep(5)
            return True

    except Exception as e:
        log(f"❌ Error al abrir chat con {numero}: {e}")
        return False

def enviar_mensajes(driver, pendientes, todos):
    log("📤 Enviando mensajes automáticamente...")

    for msg in pendientes:
        num, txt = msg["telefono"], msg["mensaje"]
        log(f"➡️ Intentando enviar a {num}...")

        if not abrir_chat(driver, num):
            log(f"⚠️ Saltando {num} (no se pudo abrir el chat)")
            continue

        try:
            caja = WebDriverWait(driver, 30).until(
                EC.element_to_be_clickable((By.CSS_SELECTOR,
                    "footer div[contenteditable='true'][data-tab], footer div[role='textbox']"
                ))
            )

            ActionChains(driver) \
                .move_to_element(caja).click() \
                .send_keys(txt) \
                .send_keys(Keys.ENTER) \
                .perform()

            log(f"✅ Mensaje enviado a {num}")

            # Marcar como enviado
            for m in todos:
                if m["telefono"] == num and m["mensaje"] == txt:
                    m["enviado"] = True
                    break

        except Exception as e:
            log(f"❌ Error enviando a {num}: {e}")

        time.sleep(4)

    guardar_mensajes_actualizados(todos)
    log("🏁 Proceso finalizado.")

if __name__ == "__main__":
    log("📤 Iniciando envío automático de WhatsApp...")

    try:
        driver = iniciar_driver()
    except Exception as e:
        log(f"❌ Error iniciando ChromeDriver: {e}")
        sys.exit(1)

    driver.get("https://web.whatsapp.com")
    esperar_carga_inicial(driver)

    pendientes, todos = cargar_mensajes()
    if pendientes:
        enviar_mensajes(driver, pendientes, todos)
    else:
        log("📭 No hay mensajes pendientes por enviar.")