-- Optional sample data. Import after pharmacy_pos.sql, on a fresh database.
-- Prices and batch numbers are invented. Do not import on a live shop.
USE `pharmacy_pos`;
SET NAMES utf8mb4;

-- pharmacist / pharma123 and cashier / cashier123
INSERT INTO users (username, full_name, password_hash, role, must_change_password) VALUES
('pharmacist', 'Demo Pharmacist', '$2y$10$FCzeLORWSBq/8urjvXVCHu/6gIdIm8SXsrU6HV9cImvtrnDmbUJUK', 'pharmacist', 0),
('cashier', 'Demo Cashier', '$2y$10$GEHOqtez2.9BXhewdov2V.VqiSs0O6IA0/cYzYKBxzgLwGISPMxDG', 'cashier', 0);

INSERT INTO suppliers (name, contact_person, phone) VALUES
('Northgate Medical Supply', 'Orders desk', '555-0110'),
('Harbour Pharma Wholesale', 'Accounts', '555-0142');

INSERT INTO customers (name, phone, allergies) VALUES
('Wanjiru Okafor', '555-0171', 'Penicillin'),
('Tomasz Lindqvist', '555-0186', '');

INSERT INTO medicines (barcode,name,generic_name,strength,form,unit,category_id,sell_price,tax_rate,reorder_level,shelf,rx_required)
SELECT d.barcode,d.name,d.generic_name,d.strength,d.form,d.unit,c.id,d.price,d.tax,d.reorder_level,d.shelf,d.rx FROM (
  SELECT '2000000000015' barcode,'Paracetamol' name,'Acetaminophen' generic_name,'500 mg' strength,'Tablet' form,'pack of 16' unit,'Analgesics' cat,2.50 price,0 tax,30 reorder_level,'A1' shelf,0 rx
  UNION ALL SELECT '2000000000022','Ibuprofen','Ibuprofen','200 mg','Tablet','pack of 16','Analgesics',3.20,0,25,'A1',0
  UNION ALL SELECT '2000000000039','Aspirin','Acetylsalicylic acid','75 mg','Tablet','pack of 28','Cardiovascular',2.80,0,20,'A2',0
  UNION ALL SELECT '2000000000046','Amoxicillin','Amoxicillin','500 mg','Capsule','strip of 10','Antibiotics',6.40,0,20,'RX1',1
  UNION ALL SELECT '2000000000053','Azithromycin','Azithromycin','250 mg','Tablet','pack of 6','Antibiotics',11.90,0,10,'RX1',1
  UNION ALL SELECT '2000000000060','Cetirizine','Cetirizine','10 mg','Tablet','pack of 30','Antihistamines',5.75,0,15,'B1',0
  UNION ALL SELECT '2000000000077','Loratadine','Loratadine','10 mg','Tablet','pack of 14','Antihistamines',4.60,0,15,'B1',0
  UNION ALL SELECT '2000000000084','Amlodipine','Amlodipine','5 mg','Tablet','pack of 28','Cardiovascular',7.30,0,20,'RX2',1
  UNION ALL SELECT '2000000000091','Metformin','Metformin','500 mg','Tablet','pack of 28','Diabetes',5.10,0,25,'RX3',1
  UNION ALL SELECT '2000000000107','Omeprazole','Omeprazole','20 mg','Capsule','pack of 14','Gastrointestinal',6.95,0,15,'B3',0
  UNION ALL SELECT '2000000000114','Oral rehydration salts','ORS','20.5 g','Sachet','box of 10','Gastrointestinal',4.25,0,20,'B3',0
  UNION ALL SELECT '2000000000121','Cough syrup','Dextromethorphan','100 ml','Syrup','bottle','Cough and cold',6.80,5,12,'B2',0
  UNION ALL SELECT '2000000000138','Vitamin C','Ascorbic acid','1000 mg','Effervescent tablet','tube of 20','Vitamins and supplements',5.99,10,15,'C1',0
  UNION ALL SELECT '2000000000145','Hydrocortisone cream','Hydrocortisone','1%','Cream','15 g tube','Skin care',4.90,0,10,'C2',0
  UNION ALL SELECT '2000000000152','Adhesive bandages','','Assorted','Dressing','box of 40','First aid',3.45,10,15,'C3',0
  UNION ALL SELECT '2000000000169','Hand sanitiser','Ethanol 70%','250 ml','Gel','bottle','Personal care',3.99,10,20,'C4',0
) d JOIN categories c ON c.name=d.cat;

INSERT INTO purchases (supplier_id,invoice_no,purchase_date,total,amount_paid,notes,user_id)
SELECT s.id,'DEMO-1',CURDATE(),0,0,'Opening demo stock',u.id FROM suppliers s JOIN users u ON u.username='admin' ORDER BY s.id LIMIT 1;
SET @p = LAST_INSERT_ID();

INSERT INTO batches (medicine_id,purchase_id,batch_no,expiry_date,unit_cost,qty_received,qty)
SELECT id,@p,CONCAT('N',LPAD(id,4,'0'),'A'),DATE_ADD(CURDATE(),INTERVAL 14 MONTH),ROUND(sell_price*0.62,2),60,60 FROM medicines WHERE name NOT IN ('Azithromycin','Loratadine');
-- Short-dated, already expired and low-stock examples.
INSERT INTO batches (medicine_id,purchase_id,batch_no,expiry_date,unit_cost,qty_received,qty)
SELECT id,@p,'SHORT-01',DATE_ADD(CURDATE(),INTERVAL 40 DAY),ROUND(sell_price*0.60,2),12,12 FROM medicines WHERE name IN ('Paracetamol','Omeprazole');
INSERT INTO batches (medicine_id,purchase_id,batch_no,expiry_date,unit_cost,qty_received,qty)
SELECT id,@p,'OLD-01',DATE_SUB(CURDATE(),INTERVAL 5 DAY),ROUND(sell_price*0.60,2),7,7 FROM medicines WHERE name='Cough syrup';
INSERT INTO batches (medicine_id,purchase_id,batch_no,expiry_date,unit_cost,qty_received,qty)
SELECT id,@p,'LOW-01',DATE_ADD(CURDATE(),INTERVAL 9 MONTH),ROUND(sell_price*0.62,2),4,4 FROM medicines WHERE name='Azithromycin';

INSERT INTO stock_movements (medicine_id,batch_id,type,qty_change,reference,note,user_id)
SELECT b.medicine_id,b.id,'purchase',b.qty,CONCAT('PUR-',@p),'Demo stock',p.user_id FROM batches b JOIN purchases p ON p.id=b.purchase_id WHERE b.purchase_id=@p;
UPDATE purchases SET total=(SELECT SUM(qty_received*unit_cost) FROM batches WHERE purchase_id=@p) WHERE id=@p;
