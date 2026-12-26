"""Build the client guide. Run with the bundled Python runtime (reportlab)."""
from pathlib import Path
from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Image, Table, TableStyle, PageBreak, KeepTogether
from reportlab.lib import colors
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.enums import TA_LEFT
from reportlab.lib.pagesizes import A4

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'output/pdf/scale-client-guide.pdf';OUT.parent.mkdir(parents=True,exist_ok=True)
styles=getSampleStyleSheet()
styles.add(ParagraphStyle(name='TitleGreen',fontName='Helvetica-Bold',fontSize=29,leading=34,textColor=colors.HexColor('#123f30'),spaceAfter=15))
styles.add(ParagraphStyle(name='Kicker',fontName='Helvetica-Bold',fontSize=10,leading=14,textColor=colors.HexColor('#16825e'),spaceAfter=9))
styles.add(ParagraphStyle(name='BodyGuide',fontName='Helvetica',fontSize=11,leading=16,spaceAfter=10,textColor=colors.HexColor('#263d36')))
styles.add(ParagraphStyle(name='SmallGuide',fontName='Helvetica',fontSize=9,leading=13,spaceAfter=8,textColor=colors.HexColor('#53645d')))
styles.add(ParagraphStyle(name='StepTitle',fontName='Helvetica-Bold',fontSize=12,leading=16,spaceAfter=4,textColor=colors.HexColor('#123f30')))
W,H=A4
story=[]
def p(t,style='BodyGuide'):return Paragraph(t,styles[style])
def add(t,style='BodyGuide'):story.append(p(t,style))
def title(k,t):add(k,'Kicker');add(t,'TitleGreen')
def step(n,t,body):story.append(KeepTogether([p(f'{n}. {t}','StepTitle'),p(body)]))
def note(t):
 table=Table([[p(t)]],colWidths=[W-100]);table.setStyle(TableStyle([('BACKGROUND',(0,0),(-1,-1),colors.HexColor('#edf7f1')),('BOX',(0,0),(-1,-1),0.6,colors.HexColor('#bddacb')),('LEFTPADDING',(0,0),(-1,-1),13),('RIGHTPADDING',(0,0),(-1,-1),13),('TOPPADDING',(0,0),(-1,-1),12),('BOTTOMPADDING',(0,0),(-1,-1),3)]));story.extend([table,Spacer(1,13)])
def table(rows,widths):
 content=[[p(str(c),'SmallGuide') for c in row] for row in rows]
 t=Table(content,colWidths=widths,hAlign='LEFT');t.setStyle(TableStyle([('BACKGROUND',(0,0),(-1,0),colors.HexColor('#e2efe8')),('VALIGN',(0,0),(-1,-1),'TOP'),('LINEBELOW',(0,0),(-1,-1),0.5,colors.HexColor('#d9e2dd')),('LEFTPADDING',(0,0),(-1,-1),10),('RIGHTPADDING',(0,0),(-1,-1),10),('TOPPADDING',(0,0),(-1,-1),9),('BOTTOMPADDING',(0,0),(-1,-1),3)]));story.extend([t,Spacer(1,12)])
def page():story.append(PageBreak())
def photo(path,maxw,maxh):
 if path.exists():
  from PIL import Image as PILImage
  with PILImage.open(path) as im:iw,ih=im.size
  factor=min(maxw/iw,maxh/ih);story.extend([Image(str(path),iw*factor,ih*factor),Spacer(1,12)])

title('CLIENT GUIDE | CITYPOS CP-LWS201-BLA','Connect your scale.<br/>Receive weight automatically.')
add('Live weighing and price calculation for your supermarket POS. A guide for the shop owner and cashier.')
photo(ROOT/'docs/assets/citypos-scale.png',220,220)
note('<b>How it works:</b> scale net weight &gt; cable &gt; cashier PC or laptop &gt; selected product price &gt; cart. The POS receives the weight automatically; the cashier selects the product and reviews the total.')
table([['You need','Check with your supplier'],['Scale output','Confirm this exact unit can send continuous live net weight through its 9-pin RS232 socket. Its model name and sockets alone cannot confirm the protocol.'],['Computer connection','Correct RS232 cable and pinout. If the PC has no serial port, use a compatible USB-to-RS232 adapter and install its driver.'],['Browser','Desktop Chrome or Edge. Open the POS through HTTPS, or localhost when it is hosted on that same computer.']],[150,W-250])
add('<b>Client testing is required:</b> software checks used simulated scale messages. Your physical CITYPOS unit has not been connected or tested during development. Ask the supplier to confirm its actual output and connection settings, then follow the known-weight checks in this guide.','SmallGuide')
page()

title('1 | FIRST-TIME CONNECTION','Connect to the PC or laptop')
step(1,'Get the correct cable','Show your supplier the scale photo. Ask for the correct cable for its <b>9-pin RS232 port</b>, plus a USB-to-RS232 adapter if the laptop needs one. The supplier must confirm straight versus crossed wiring and the adapter driver. Do not use a USB-A-to-USB-A cable between the scale and laptop.')
step(2,'Ask the supplier to enable live weight output','Tell them: "We need continuous <b>net weight</b> sent to our PC, in kg or g, with stable/unstable information." Ask for the output format, baud rate, data bits, parity and stop bits. Some label-printing scales use their ports for programming only; live weighing must be confirmed for this exact unit.')
step(3,'Connect the cable','Connect the serial cable to the scale, and the adapter to the PC. Turn on the scale. Install the adapter driver supplied for that computer. Close any other scale program that is using the port. Keep the tray empty and zero the scale.')
step(4,'Set the connection in the system','A manager opens <b>Settings &gt; Weighing scale</b>, enters the supplier-confirmed serial values and saves. The defaults are examples, not confirmed CITYPOS settings. Reload the POS after changing them.')
step(5,'Select the serial port once','In the POS press <b>F8</b> or select <b>Weigh</b>. Select <b>Connect scale to this computer</b>. In the browser window, select the supplier-identified serial port, then allow access. The weight will appear when the scale sends a supported message.')
note('<b>After the first connection:</b> the system remembers the chosen port during this POS page session and reconnects when you reopen the weighing popup. After reloading the page, select Connect again. Selecting Disconnect clears that page-session choice.')
add('If nothing appears, a manager can expand <b>Connection help</b> in the popup to see the last received message. Record this message and the serial settings for the installer. A network cable or the scale\'s USB-host socket is not a replacement for this serial connection.','SmallGuide')
page()

title('2 | MANAGER SETUP','Prepare products & access')
step(1,'Enable the module once','Your installer sets <b>SCALE=true</b> on the server, applies the supplied database updates and refreshes the configuration. This is the only server setup step. SCALE=false or a missing switch hides the weighing popup, scale settings and permissions, and blocks scale links.')
step(2,'Give staff the right access','Open <b>Settings &gt; Roles &amp; permissions</b>. Under <b>Weighing scale</b>, allow cashiers to <b>Weigh products in POS</b>. Only managers need <b>Manage scale connection and products</b>. Staff applying a discount also need the normal POS <b>Apply discounts</b> permission.')
step(3,'Check product units and prices','Each weighed product must have a primary unit of <b>kg</b> or <b>g</b>. Its price and stock must use that same unit. For kg, allow decimal quantities and set <b>Settings &gt; System &gt; Quantity decimal places</b> to <b>3</b>. Example: a price of Rs. 200 for a kg product means Rs. 200 per kg.')
step(4,'Enable products for weighing','In <b>Settings &gt; Weighing scale</b>, search for the product under <b>Scale products</b> and select <b>Enable live weighing</b>. Cashiers can then select it in the popup. The computer selects the product and price; the scale supplies its net weight.')
step(5,'Set weighing preferences','Choose the shortcut key, maximum scale capacity (up to 30 kg for this setup), serial settings and whether staff may apply manual line discounts. The normal store discount limits still apply. Match maximum capacity to the device rating.')
table([['Serial message format supported','What happens'],['ST,NT,0.750kg','Stable net weight; the POS can price it and allow Add.'],['US,NT,0.750kg','Unstable net weight; Add stays disabled.'],['0.750 kg or 750 g (plain format)','The weight arrives automatically. Since no stability status is sent, the cashier must confirm the display is stable. Choose Plain in settings only if this is the actual output.']],[205,W-305])
add('Messages must end with a new line or carriage return and contain one net weight in kg or g. Different formats or scales requiring a polling command need a protocol adapter from your installer. No device commands are guessed or sent.','SmallGuide')
page()

title('3 | CASHIER DAILY USE','Weigh, review, add')
step(1,'Open the popup and choose a product','Open your register, then press <b>F8</b> or select <b>Weigh</b>. On some keyboards use <b>Fn + F8</b>. Connect the scale if needed. Search for the product and select it. If there are several selling prices or stock batches, select the correct one.')
step(2,'Place the goods on the scale','If using a container, first tare it using the scale\'s own tare button. Place the goods on the tray. The system receives net weight automatically and recalculates the price when the weight changes. Wait for <b>Stable net weight</b>.')
step(3,'Review the discount and total','Use <b>Display weight in</b> to show kg or g. The price remains correct because the product uses its own primary unit. Keep its default discount, or use the permitted discount controls. The amount discount applies to this weighed line.')
step(4,'Add once, then take payment','Select <b>Add weighed item to cart</b>. Check the quantity in the cart and remove the goods. Continue billing normally. Checkout applies bill discounts, tax and payment fees. Adding a measured item does not itself complete a sale.')
note('<b>Price example:</b> 750 g = 0.750 kg. At Rs. 200 per kg, the price is Rs. 150. A 10% line discount gives Rs. 135. Changing the display to grams keeps the same total.')
page()
title('SCREEN REFERENCE','Live weight at a glance')
photo(ROOT/'output/playwright/scale-popup-desktop.png',W-100,520)
add('Demonstration screen with simulated live readings and example prices. On smaller screens, scroll inside the popup; the total and Add button stay at the bottom.','SmallGuide')
page()

title('4 | CLIENT TEST & HELP','Check before customer sales')
add('Complete this test with the supplier or installer. Use known test weights approved for checking your scale.')
for text in [
 'With the tray empty, zero the scale; the POS must not add a zero-weight item.',
 'Place a known weight on the scale. The scale display and POS must show the same net weight.',
 'Change the weight. Check that the POS weight and price update automatically.',
 'Show the same reading in kg and g. The price must stay the same.',
 'Test a container tare, a line discount and a second product with another unit price.',
 'Add the measured item and complete a test bill. Check quantity, receipt total and exact stock deduction.',
 'Remove or disconnect the cable. An old reading must stop being usable; it expires after 3 seconds without a fresh message.',
 'Close and reopen the popup. Check automatic reconnection during the same page session.'
]:add('[  ] '+text,'SmallGuide')
table([['Problem','What to check'],['No Weigh button or products','Check SCALE=true, role access, developer controls and the open register. A manager must enable eligible kg/g products in Scale settings.'],['No serial port in the browser','Use desktop Chrome or Edge, HTTPS or localhost, the correct adapter driver and the supplier-identified port. Close other programs using the port.'],['Connected, but no weight','Confirm continuous net-weight output is enabled. Open Connection help and record the last received message. Check cable wiring, baud rate, parity and message format.'],['Wrong weight or price','Check kg versus g, tare, product primary unit, stock price and the actual serial output. Do not complete a sale until they match.'],['Add stays disabled','A fresh, stable, positive reading and a selected product/price are required. Check capacity, stock, quantity precision and discount limits.']],[160,W-260])
add('If the actual output is different, give your installer the scale model, serial settings, last received message and a photo of the weight display. They can match the protocol. Never send passwords.','SmallGuide')
add('<link href="https://citypos.me/products-details?item=CP-LWS201" color="#16825e">CITYPOS product specifications</link> list RS232, Ethernet and USB-host interfaces; the exact live output still needs supplier confirmation. <link href="https://developer.chrome.com/docs/capabilities/serial" color="#16825e">Chrome Web Serial documentation</link> describes supported browser connections.','SmallGuide')

def footer(c,doc):
 c.setStrokeColor(colors.HexColor('#d9e2dd'));c.line(50,43,W-50,43)
 c.setFont('Helvetica',8);c.setFillColor(colors.HexColor('#60746a'));c.drawString(50,29,'SUPERMARKET POS | Scale setup and daily use');c.drawRightString(W-50,29,f'{doc.page}')
SimpleDocTemplate(str(OUT),pagesize=A4,leftMargin=50,rightMargin=50,topMargin=45,bottomMargin=57,title='Scale setup and daily use - CITYPOS CP-LWS201-BLA',author='Supermarket POS').build(story,onFirstPage=footer,onLaterPages=footer)
print(OUT)
