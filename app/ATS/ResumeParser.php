<?php
/**
 * Ada Theme - Resume Parser
 *
 * @package AdaTheme\ATS
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\ATS;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resume Parser Class
 * Handles PDF text extraction, contact information extraction, and skills extraction
 */
class ResumeParser {

	/**
	 * Parse resume file (PDF or Word) and extract data
	 *
	 * @param string $file_path Path to resume file
	 * @param string $file_type MIME type of the file
	 * @return array Parsed data with text, contact info, and skills
	 */
	public static function parse_resume( $file_path, $file_type = 'application/pdf' ) {
		error_log( 'Ada Resume Parser: parse_resume called with file_path=' . $file_path . ', file_type=' . $file_type );
		
		// Validate file path
		if ( empty( $file_path ) ) {
			error_log( 'Ada Resume Parser: Empty file path provided' );
			return array(
				'success' => false,
				'error'   => __( 'No file path provided', 'ada-theme' ),
			);
		}
		
		// Route to appropriate parser based on file type
		if ( 'application/pdf' === $file_type ) {
			error_log( 'Ada Resume Parser: Routing to PDF parser' );
			return self::parse_pdf( $file_path );
		} elseif ( in_array( $file_type, array( 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ), true ) ) {
			error_log( 'Ada Resume Parser: Routing to Word parser' );
			return self::parse_word( $file_path, $file_type );
		} else {
			error_log( 'Ada Resume Parser: Unsupported file type: ' . $file_type );
			return array(
				'success' => false,
				'error'   => __( 'Unsupported file type: ', 'ada-theme' ) . $file_type,
			);
		}
	}

	/**
	 * Parse PDF file and extract data
	 *
	 * @param string $file_path Path to PDF file
	 * @return array Parsed data with text, contact info, and skills
	 */
	public static function parse_pdf( $file_path ) {
		try {
			// Validate file exists
			if ( ! file_exists( $file_path ) ) {
				error_log( 'Ada Resume Parser: File does not exist - ' . $file_path );
				return array(
					'success' => false,
					'error'   => __( 'File not found', 'ada-theme' ),
				);
			}
			
			// Check if file is readable
			if ( ! is_readable( $file_path ) ) {
				error_log( 'Ada Resume Parser: File is not readable - ' . $file_path );
				return array(
					'success' => false,
					'error'   => __( 'File is not readable', 'ada-theme' ),
				);
			}
			
			// Extract raw text from PDF
			$raw_text = self::extract_text_from_pdf( $file_path );
			
			if ( empty( $raw_text ) ) {
				error_log( 'Ada Resume Parser: No text extracted from PDF - ' . $file_path );
				error_log( 'Ada Resume Parser: File size - ' . filesize( $file_path ) . ' bytes' );
				return array(
					'success' => false,
					'error'   => __( 'Could not extract text from PDF. The PDF may be image-based or corrupted.', 'ada-theme' ),
				);
			}
			
			error_log( 'Ada Resume Parser: Successfully extracted ' . strlen( $raw_text ) . ' characters from PDF' );

			// Preprocess content
			$preprocessed_text = self::preprocess_resume_text( $raw_text );

			// Extract contact information
			$contact_info = self::extract_contact_information( $preprocessed_text );

			// Extract skills (use preprocessed text, don't remove contact info)
			$skills = self::extract_skills( $preprocessed_text );

			return array(
				'success'      => true,
				'raw_text'     => $raw_text,
				'cleaned_text' => $preprocessed_text, // Use preprocessed text (no removal)
				'contact_info' => $contact_info,
				'skills'       => $skills,
			);

		} catch ( \Exception $e ) {
			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Extract text from PDF using Smalot/PdfParser
	 *
	 * @param string $file_path Path to PDF file
	 * @return string Extracted text
	 */
	private static function extract_text_from_pdf( $file_path ) {
		if ( ! class_exists( '\\Smalot\\PdfParser\\Parser' ) ) {
			error_log( 'Ada Resume Parser: Smalot\\PdfParser\\Parser class not found. Check if composer dependencies are installed.' );
			error_log( 'Ada Resume Parser: Attempting to load composer autoloader...' );
			
			// Try to load composer autoloader if not already loaded
			$autoloader_path = dirname( dirname( dirname( __FILE__ ) ) ) . '/vendor/autoload.php';
			if ( file_exists( $autoloader_path ) ) {
				require_once $autoloader_path;
				error_log( 'Ada Resume Parser: Composer autoloader loaded from ' . $autoloader_path );
			} else {
				error_log( 'Ada Resume Parser: Composer autoloader not found at ' . $autoloader_path );
			}
			
			// Check again after loading autoloader
			if ( ! class_exists( '\\Smalot\\PdfParser\\Parser' ) ) {
				error_log( 'Ada Resume Parser: Smalot\\PdfParser\\Parser class still not found after loading autoloader' );
			return '';
			}
		}

		try {
			error_log( 'Ada Resume Parser: Attempting to parse PDF - ' . $file_path );
			$parser = new \Smalot\PdfParser\Parser();
			$pdf    = $parser->parseFile( $file_path );
			
			if ( ! $pdf ) {
				error_log( 'Ada Resume Parser: Failed to parse PDF file - parser returned null' );
				return '';
			}
			
			$text = $pdf->getText();
			
			if ( empty( $text ) ) {
				error_log( 'Ada Resume Parser: PDF parsed but getText() returned empty string' );
				// Try to get pages individually
				$pages = $pdf->getPages();
				if ( ! empty( $pages ) ) {
					error_log( 'Ada Resume Parser: PDF has ' . count( $pages ) . ' pages' );
					$all_text = '';
					foreach ( $pages as $page ) {
						$page_text = $page->getText();
						if ( ! empty( $page_text ) ) {
							$all_text .= $page_text . "\n";
						}
					}
					if ( ! empty( $all_text ) ) {
						error_log( 'Ada Resume Parser: Successfully extracted text from individual pages' );
						return trim( $all_text );
					}
				}
			}

			$trimmed_text = trim( $text );
			error_log( 'Ada Resume Parser: Extracted ' . strlen( $trimmed_text ) . ' characters from PDF' );
			return $trimmed_text;
		} catch ( \Exception $e ) {
			error_log( 'Ada Resume Parser: Exception extracting text - ' . $e->getMessage() );
			error_log( 'Ada Resume Parser: Exception trace - ' . $e->getTraceAsString() );
			return '';
		} catch ( \Error $e ) {
			error_log( 'Ada Resume Parser: Fatal error extracting text - ' . $e->getMessage() );
			error_log( 'Ada Resume Parser: Error trace - ' . $e->getTraceAsString() );
			return '';
		}
	}

	/**
	 * Preprocess resume text to clean up PDF artifacts
	 *
	 * @param string $text Raw text
	 * @return string Cleaned text
	 */
	private static function preprocess_resume_text( $text ) {
		// Keep line breaks so later sectioning can use resume structure.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// Drop leftover PDF control characters and bullet artifacts, including DEL.
		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $text );

		// Collapse spaces and tabs on each line, but keep newlines.
		$text = preg_replace( '/[^\S\n]+/', ' ', $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );

		// Fix character encoding issues
		$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );

		return trim( $text );
	}

	/**
	 * Extract contact information from text
	 *
	 * @param string $text Resume text
	 * @return array Contact information (name, email, phone)
	 */
	private static function extract_contact_information( $text ) {
		$contact_info = array(
			'name'  => '',
			'email' => '',
			'phone' => '',
		);

		// Extract email
		$email_patterns = array(
			'/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
		);

		foreach ( $email_patterns as $pattern ) {
			if ( preg_match( $pattern, $text, $matches ) ) {
				$contact_info['email'] = $matches[0];
				break;
			}
		}

		// Extract phone. Do not use \b immediately before "("; that is not a word boundary.
		$phone_patterns = array(
			'/(?<!\d)\(\d{3}\)\s*\d{3}[-.\s]?\d{4}(?!\d)/',
			'/(?<!\d)\+\d{1,3}[-.\s]?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}(?!\d)/',
			'/(?<!\d)\d{3}[-.\s]+\d{3}[-.\s]+\d{4}(?!\d)/',
			'/(?<!\d)\d{10}(?!\d)/',
		);

		foreach ( $phone_patterns as $pattern ) {
			if ( preg_match( $pattern, $text, $matches ) ) {
				$contact_info['phone'] = $matches[0];
				break;
			}
		}

		// Extract name (from first few lines, looking for capitalized name patterns)
		$lines = explode( "\n", $text );
		$header_lines = array_slice( $lines, 0, 5 );
		$header_text  = implode( "\n", $header_lines );

		$name_patterns = array(
			'/\b[A-Z][a-z]+\s+[A-Z]\.\s+[A-Z][a-z]+\b/',
			'/\b[A-Z][a-z]+\s+[A-Z][a-z]+\s+[A-Z][a-z]+\b/',
			'/\b[A-Z][a-z]+\s+[A-Z][a-z]+\b/',
		);

		foreach ( $name_patterns as $pattern ) {
			if ( preg_match( $pattern, $header_text, $matches ) ) {
				$potential_name = $matches[0];
				// Check if it's likely a name (not part of a sentence)
				$context = substr( $header_text, max( 0, strpos( $header_text, $potential_name ) - 20 ), 40 );
				if ( ! preg_match( '/(?:at|with|for|from|to|in|the|and|or|but|is|are|was|were)\s+[A-Z][a-z]+/i', $context ) ) {
					$contact_info['name'] = $potential_name;
					break;
				}
			}
		}

		return $contact_info;
	}

	/**
	 * Remove contact information from text
	 *
	 * @param string $text Resume text
	 * @return string Text with contact info removed
	 */
	private static function remove_contact_information( $text ) {
		// Remove emails
		$text = preg_replace( '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/', '[EMAIL REMOVED]', $text );

		// Remove phones
		$text = preg_replace( '/\b\d{3}[-.\s]+\d{3}[-.\s]+\d{4}\b/', '[PHONE REMOVED]', $text );
		$text = preg_replace( '/\b\(\d{3}\)\s?\d{3}[-.\s]?\d{4}\b/', '[PHONE REMOVED]', $text );
		$text = preg_replace( '/\b\+\d{1,3}[-.\s]?\d{3}[-.\s]?\d{3}[-.\s]?\d{4}\b/', '[PHONE REMOVED]', $text );

		// Remove URLs
		$text = preg_replace( '/\bhttps?:\/\/[^\s<>"]+\b/', '[URL REMOVED]', $text );
		$text = preg_replace( '/\bwww\.[^\s<>"]+\b/', '[URL REMOVED]', $text );

		return $text;
	}

	/**
	 * Extract skills from resume text
	 *
	 * @param string $text Resume text
	 * @return array Array of skill strings
	 */
	private static function extract_skills( $text ) {
		// Comprehensive skills patterns (from public-resume-database plugin)
		$skill_patterns = array(
			// Programming languages
			'/\b(?:JavaScript|JS|Python|Java|C\+\+|C#|PHP|Ruby|Go|Rust|Swift|Kotlin|TypeScript|TS|HTML|CSS|SQL|NoSQL|MongoDB|PostgreSQL|MySQL|Redis|GraphQL|REST|API)\b/i',
			
			// Frameworks and libraries
			'/\b(?:React|Angular|Vue|Node\.js|Express|Django|Flask|Laravel|Spring|ASP\.NET|jQuery|Bootstrap|Tailwind|Sass|Less|Webpack|Babel|Git|Docker|Kubernetes|AWS|Azure|GCP|Heroku|Vercel|Netlify)\b/i',
			
			// Design and creative tools
			'/\b(?:Photoshop|Illustrator|InDesign|Figma|Sketch|Adobe|Canva|Premiere|After Effects|Blender|Maya|3D|UI|UX|Design|Graphic|Visual|Branding|Typography)\b/i',
			
			// Business and office tools
			'/\b(?:Excel|Word|PowerPoint|Outlook|Google Sheets|Slack|Teams|Zoom|Salesforce|HubSpot|QuickBooks|SAP|Oracle|Microsoft Office|Google Workspace)\b/i',
			
			// Marketing and analytics
			'/\b(?:SEO|SEM|Google Analytics|Facebook Ads|Google Ads|Email Marketing|Content Marketing|Social Media|PPC|CRM|Marketing Automation|A\/B Testing|Conversion Optimization)\b/i',
			
			// Project management
			'/\b(?:Agile|Scrum|Kanban|Jira|Trello|Asana|Basecamp|Project Management|PMP|PRINCE2|Lean|Six Sigma|Process Improvement)\b/i',
			
			// Data and analytics
			'/\b(?:Data Analysis|Statistics|R|SAS|SPSS|Tableau|Power BI|Machine Learning|AI|Artificial Intelligence|Big Data|Hadoop|Spark|Pandas|NumPy|Matplotlib|Seaborn)\b/i',
			
			// Soft skills
			'/\b(?:Leadership|Management|Communication|Teamwork|Problem Solving|Critical Thinking|Time Management|Organization|Customer Service|Sales|Negotiation|Presentation|Public Speaking|Mentoring|Training)\b/i',
			
			// Industry-specific skills
			'/\b(?:Accounting|Finance|Budgeting|Forecasting|Auditing|Tax|Compliance|Legal|Regulatory|Healthcare|Medical|Nursing|Pharmaceutical|Clinical|Research|Laboratory|Manufacturing|Quality Control|Supply Chain|Logistics|Operations|HR|Human Resources|Recruitment|Talent Acquisition|Benefits|Compensation)\b/i',
			
			// Comprehensive skills list - Technology and Programming (from public-resume-database)
			'/\b(?:\.NET|3D modeling|3D printing|A\/B testing|account management|accounting|accounts payable|accounts receivable|acquisition|acquisitions|ADA|adaptability|administrative support|admissions|Adobe|Adobe Creative Suite|advertising|affiliate|Agile|Agile methodology|algorithms|alliances|analysis|analytical|analytical skills|analytics|analyze data|analyzing data|Android|animation|annual budget|API|APIs|architecture|architectures|art restoration|artificial intelligence|assembly|asset management|astronomy|attention to detail|audio|audit|auditing|AutoCAD|automation|aviation|AWS|banking|benchmark|beverage|BI|big data|billing|bioinformatics|biology|blockchain auditing|blockchain development|blockchain security|blockchain technology|brand|branding|broadcast|broadcasting|budget|budget management|budgeting|build relationships|business administration|business analysis|business cases|business continuity|business development|business intelligence|business issues|business management|business planning|business plans|business process|business requirements|business stakeholders|business strategy|business systems)\b/i',
			
			// Programming Languages and Technical Skills (from public-resume-database)
			'/\b(?:C \\(programming language\\)|D \\(programming language\\)|C#|C\+\+|case management|cash flow|certification|CFA|change management|chemicals|chemistry|circuits|Cisco|client relationships|client service|client services|cloud|CMS|co-op|coaching|COBOL|coding|commissioning|complex projects|compliance|computer applications|computer science|computer software|construction|consulting|consulting experience|consulting services|consumers|content|continuous improvement|contract management|contracts|controls|conversion|correspondence|cost effective|cost reduction|counsel|counseling|CPG|CPR|CRM|cross-functional team|CSS|cultural anthropology|customer experience|customer requirements|customer service|customer-facing|cycling|daily operations|data analysis|data center|data collection|data entry|data management|data quality|data science|data visualization|database|database management|datasets|deep learning|deposits|design|development activities|DevOps|digital marketing|digital media|disaster preparedness|distribution|DNS|documentation|documenting|drafting|drawings|driving record|drone piloting|drone programming|due diligence|dynamic environment)\b/i',
			
			// E-commerce and Business Systems (from public-resume-database)
			'/\b(?:e-commerce|ecommerce|economics|editing|editorial|electric vehicle maintenance|electrical|electrical engineering|electronics|EMEA|emergency medical response|employee engagement|employee relations|end user|engagement|engineering|environmental science|ERP|ethical hacking|ethical investing|ETL|event planning|expenses|experimental|experiments|external partners|fabrication|Facebook|fashion|fashion design|FDA|field sales|filing|finance|financial analysis|financial management|financial performance|financial reporting|financial reports|financial services|financial statements|financing|fitness|fitness training|flex|forecasting|forecasts|forensic science|Fortran|frameworks|front-end|fulfillment|fundraising|GAAP|game development|general ledger|geographical information systems \\(GIS\\)|geospatial analysis|German|GIS|Go|governance|graphic design|green building design|hardware|Haskell|health|healthcare|help desk|higher education|history|hospital|hospitality|hotel|hotels|HRIS|HTML|HTML5|human resource|human resources|IBM|immigration|in-store|InDesign|industry experience|industry trends|information management|information security|information system|information systems|information technology|installation|instructional design|instrumentation|internal audit|internal communications|internal controls|internal customers|internal stakeholders|international|internet of things \\(IoT\\)|internship|interpretation|intranet|inventory|inventory management|investigate|investigation|investigations|invoices|invoicing|iOS|iPhone|ISO|IT infrastructure|ITIL)\b/i',
			
			// Programming and Development - Comprehensive (from public-resume-database)
			'/\b(?:Java|Jira|journal entries|journalism|key performance indicators|Kotlin|KPI|KPIs|LAN|language translation|law enforcement|leadership development|lean|legal|legal research|legislation|licensing|life cycle|lifecycle|lighting|Linux|Lisp|litigation|logistics|Lua|machine learning|machine vision|manage projects|management consulting|management experience|market research|marketing|marketing materials|marketing plans|marketing programs|marketing strategy|mathematics|MATLAB|matrix|mechanical engineering|media relations|medical device|medical diagnosis|merchandising|meteorology|metrics|Microsoft Excel|Microsoft Office|Microsoft Office Suite|Microsoft Outlook|medical|MOM|Microsoft PowerPoint|Microsoft Teams|Microsoft Word|migration|mining|MIS|mobile|mobile app development|modeling|mortgage|MS Excel|MS Office|MS Project|music production|natural language processing|negotiation|networking|non-profit|nursing|office software|on-boarding|on-call|operating systems|operational excellence|operations|operations management|Oracle|ordering|OS|outreach|outsourcing|paralegal|partnership|partnerships|payments|payroll|PeopleSoft|performance improvement|performance management|performance metrics|Perl|pharmaceutical|pharmacy|philosophy|phone calls|photography|Photoshop|PHP|physical security|physical therapy|physics|PL\/SQL|PMP|policies|portfolio management|positioning|PR|presentation|presentations|problem solving|process development|process improvement|process improvements|procurement|product design|product development|product knowledge|product line|product management|product marketing|product quality|program development|program management|programming|project delivery|project management|project management skills|project plan|project planning|proofreading|proposal|prospecting|protocols|prototype|psychology|public health|public policy|public relations|public speaking|publications|publishing|purchase orders|purchasing|Python|QA|quality assurance|quality control|quality management|quality standards|quantum computing|quantum cryptography|R programming language|raw materials|real estate|real-time|reconcile|reconciliation|recruit|recruiting|recruitment|regulations|regulatory|regulatory compliance|regulatory requirements|relationship building|relationship management|renewable energy policy|renewable energy technology|repairs|reporting|research|research projects|researching|resource management|retail|retail management|retention|revenue growth|RFP|RFPs|risk assessment|risk assessments|risk management|robotics|root cause|routing|Ruby|SaaS|safety|sales|sales experience|sales goals|sales management|sales operations|Salesforce|SAP|SAS|Scala|scheduling|SCI|scripting|Scrum|SDLC|search and rescue|search engine optimization|security clearance|segmentation|SEO|service delivery|SharePoint|Six Sigma|small business|social media|social media management|software development|software development life cycle|software engineering|solar panel installation|SolidWorks|SOPs|sourcing|space exploration|specifications|speech recognition|speech synthesis|spelling|sports|spreadsheets|SQL|SQL Server|staffing|stakeholder management|standard operating procedures|standardization|startup|statistical analysis|statistics|status reports|strategic direction|strategic initiatives|strategic planning|strategic plans|strategy|strong analytical skills|supervising|supervisory experience|supply chain|supply chain management|support services|sustainability|Swift|Tableau|tablets|talent acquisition|talent management|tax|teaching|teamwork|technical|technical issues|technical knowledge|technical skills|technical support|telecom|test cases|test plans|testing|therapeutic|therapy|time management|trade shows|training|transactions|transport|transportation|travel|travel arrangements|troubleshooting|TV|Twitter|UI|UI design|underwriting|Unix|usability|user experience|UX|UX design|valid drivers license|value proposition|variances|VBScript|vendor management|vendors|Verilog|video|video editing|virtual assistant development|virtual reality|virtual reality development|VMware|warehouse|web design|web services|wilderness survival|wildlife conservation|wind turbine maintenance|Windows|workflows|writing|ChatGPT|dbt|ScrumMaster|English|Azure IoT|ESG|Data Engineering|Simulink|Security Operations Center Analyst|Information systems|Google Cloud|Datadog|Microsoft Security Operations Analyst|App development|Network infrastructure|Behavioral economics|IT fundamentals|HR analytics|Portuguese|Advertising strategy|MATLAB|Microsoft Playwright|Project planning|SAP Extended Warehouse Management|Certification and software test-taking preparation|Geometric dimensioning and tolerancing|GDT|Tricentis Tosca|FastAPI|Windows 11|Microsoft Azure Synapse Analytics|Containerization|Public relations|Marketing management|CSS Grid|Autodesk 3ds Max|Anti-money laundering|Tailwind CSS|Oracle APEX|Google Professional Cloud Security Engineer|DevSecOps|Data quality management|Notion|Backend web development|Cisco Certified Internetwork Expert Enterprise Infrastructure certification|Software design|Python|Mac basics|Foundational business planning|JSP|Coaching|Tax preparation|Marketing plan|Program Management Professional|Oracle Fusion|Redis|Ethics|Team building|Management accounting|Citrix software|Chartered Financial Analyst|Empathy|GitLab|NIST Cybersecurity Framework|Foundational computer topics|Payment processing|Kaizen|ISC2 Certified Cloud Security Professional|SAP Analytics|Problem solving|Warehouse management|Product development|NumPy|Piping|Product owner|Aruba certification|Digital transformation|Siemens NX|Financial statement|Microsoft Entra ID|Japanese|Canva|Windows 10|Microsoft Teams|Habits|Business process management|Foundational business proposal|Internal auditing|Personal productivity|Microsoft OneNote|CompTIA Advanced Security Practitioner|IBM App Connect|Figma|CompTIA PenTest|Microsoft Power Automate)\b/i',
		);

		$found_skills = array();

		foreach ( $skill_patterns as $pattern ) {
			if ( preg_match_all( $pattern, $text, $matches ) ) {
				foreach ( $matches[0] as $skill ) {
					$skill = trim( $skill );
					// Only add if it's a valid skill (matching public-resume-database validation)
					if ( ! empty( $skill ) && 
						strlen( $skill ) > 2 && 
						! preg_match( '/^\d+$/', $skill ) &&
						! preg_match( '/^\d+[A-Za-z]*$/', $skill ) && // Avoid things like "3D" being matched as "3"
						preg_match( '/[A-Za-z]/', $skill ) ) { // Must contain at least one letter
						$found_skills[] = strtolower( $skill );
					}
				}
			}
		}

		// Remove duplicates and limit to reasonable number (matching public-resume-database)
		$found_skills = array_unique( $found_skills );
		$found_skills = array_slice( $found_skills, 0, 20 ); // Limit to 20 skills max

		return array_values( $found_skills );
	}

	/**
	 * Parse Word document and extract data
	 *
	 * @param string $file_path Path to Word file
	 * @param string $file_type MIME type
	 * @return array Parsed data with text, contact info, and skills
	 */
	private static function parse_word( $file_path, $file_type ) {
		try {
			// Extract raw text from Word document
			$raw_text = self::extract_text_from_word( $file_path, $file_type );
			
			if ( empty( $raw_text ) ) {
				return array(
					'success' => false,
					'error'   => __( 'Could not extract text from Word document. The file may be corrupted or password-protected.', 'ada-theme' ),
				);
			}

			// Preprocess content
			$preprocessed_text = self::preprocess_resume_text( $raw_text );

			// Extract contact information
			$contact_info = self::extract_contact_information( $preprocessed_text );

			// Extract skills (use preprocessed text, don't remove contact info)
			$skills = self::extract_skills( $preprocessed_text );

			return array(
				'success'      => true,
				'raw_text'     => $raw_text,
				'cleaned_text' => $preprocessed_text, // Use preprocessed text (no removal)
				'contact_info' => $contact_info,
				'skills'       => $skills,
			);

		} catch ( \Exception $e ) {
			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Extract text from Word document
	 *
	 * @param string $file_path Path to Word file
	 * @param string $file_type MIME type
	 * @return string Extracted text
	 */
	private static function extract_text_from_word( $file_path, $file_type ) {
		// For .docx files (Office Open XML format)
		if ( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' === $file_type ) {
			return self::extract_text_from_docx( $file_path );
		}
		
		// For .doc files (older format)
		if ( 'application/msword' === $file_type ) {
			return self::extract_text_from_doc( $file_path );
		}
		
		return '';
	}

	/**
	 * Extract text from .docx file
	 *
	 * @param string $file_path Path to .docx file
	 * @return string Extracted text
	 */
	private static function extract_text_from_docx( $file_path ) {
		// .docx files are ZIP archives containing XML files
		$zip = new \ZipArchive();
		
		if ( $zip->open( $file_path ) !== true ) {
			error_log( 'Ada Resume Parser: Could not open DOCX file as ZIP archive' );
			return '';
		}
		
		$text = '';
		
		// Read main document XML
		$document_xml = $zip->getFromName( 'word/document.xml' );
		if ( $document_xml ) {
			// Keep paragraph and line-break structure from the Word document.
			$document_xml = preg_replace( '/<w:tab\b[^>]*\/>/', "\t", $document_xml );
			$document_xml = preg_replace( '/<w:br\b[^>]*\/>/', "\n", $document_xml );
			$document_xml = str_replace( array( '</w:p>', '</w:tr>' ), "\n", $document_xml );
			// Remove XML tags and extract text
			$text = strip_tags( $document_xml );
			// Decode XML entities
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
		}
		
		$zip->close();
		
		return trim( $text );
	}

	/**
	 * Extract text from .doc file (older format)
	 * Note: This is a basic implementation. For better results, consider using a library like phpword
	 *
	 * @param string $file_path Path to .doc file
	 * @return string Extracted text
	 */
	private static function extract_text_from_doc( $file_path ) {
		// For .doc files, we can try to extract readable text
		// This is a simplified approach - for production, consider using antiword or similar
		$content = file_get_contents( $file_path );
		
		if ( false === $content ) {
			return '';
		}
		
		// Try to extract readable text (basic approach)
		// .doc files contain binary data, so we look for readable strings
		$text = '';
		
		// Look for readable ASCII text sequences
		preg_match_all( '/[\x20-\x7E]{4,}/', $content, $matches );
		if ( ! empty( $matches[0] ) ) {
			$text = implode( ' ', $matches[0] );
		}
		
		// If that didn't work, try UTF-8 extraction
		if ( empty( $text ) ) {
			// Convert to UTF-8 and extract readable text
			$utf8_content = mb_convert_encoding( $content, 'UTF-8', 'UTF-8' );
			preg_match_all( '/[\p{L}\p{N}\p{P}\p{Z}]{10,}/u', $utf8_content, $matches );
			if ( ! empty( $matches[0] ) ) {
				$text = implode( ' ', $matches[0] );
			}
		}
		
		return trim( $text );
	}
}

